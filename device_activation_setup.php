<?php
/**
 * MotoTrack - device activation setup (all common tracker families) + SMS gateway check
 *
 * 1. Reads the protocols/ports enabled on the tracker server (Setup -> Ports).
 * 2. For every protocol that has a known SMS setup format, adds / updates a template in
 *    Resources -> GPS device activation, pointing the tracker to gps.mototrack24.com on
 *    that protocol's port. Protocols without a known format are listed (add them by hand).
 * 3. Adds the Bangladesh operators to Resources -> APN configuration (if missing).
 * 4. Checks the SMS gateway setup and the queue that sends the commands.
 * 5. Optional: sends one test SMS, or configures one tracker right now.
 *
 * Usage (on the server, from /var/www/mototrack):
 *   sudo -u www-data php device_activation_setup.php
 *   sudo -u www-data php device_activation_setup.php --test-sms=01XXXXXXXXX
 *   sudo -u www-data php device_activation_setup.php --configure=IMEI --apn=gpinternet [--protocol=gt06]
 * Options:
 *   --host=gps.mototrack24.com   tracker server host (default gps.mototrack24.com)
 *   --list                       only show the protocols and which have a template
 *   --ports=gt06:5023,h02:5013   override ports (the tracker server runs separately, so its ports
 *                                are often not in this portal's Setup -> Ports table)
 *   --sim=8801XXXXXXXXX          with --configure: SIM number to use if the device has none saved
 */

use Illuminate\Support\Facades\DB;
use Tobuli\Entities\ApnConfig;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceConfig;
use Tobuli\Entities\TrackerPort;
use Tobuli\Entities\User;
use Tobuli\Helpers\SMS\SMSGatewayManager;

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function line($t = '') { echo $t . PHP_EOL; }
function ok($t)        { line("  [OK]   $t"); }
function bad($t)       { line("  [FAIL] $t"); }
function warn($t)      { line("  [!]    $t"); }
function info($t)      { line("         $t"); }
function opt($name, $default = null)
{
    global $argv;
    foreach ($argv as $a) {
        if (strpos($a, "--$name=") === 0) return substr($a, strlen("--$name="));
    }
    return $default;
}
function mask($s)
{
    $s = (string) $s;
    return strlen($s) <= 4 ? str_repeat('*', strlen($s)) : substr($s, 0, 2) . str_repeat('*', max(3, strlen($s) - 4)) . substr($s, -2);
}
function maskUrl($url)
{
    // hide password / api key style query values
    return preg_replace_callback('/([?&](?:pass(?:word)?|pwd|api_?key|apikey|token|secret|key)=)([^&]*)/i', function ($m) {
        return $m[1] . mask(urldecode($m[2]));
    }, (string) $url);
}

$host = opt('host', 'gps.mototrack24.com');

// ---------------------------------------------------------------------------
// SMS setup formats per protocol (Traccar/GPSWox protocol name => templates).
// Placeholders: %APNNAME% %APNUSERNAME% %APNPASSWORD% (filled by the portal),
//               {HOST} {PORT} (filled here from the tracker server settings).
// Default device passwords are used (123456 / 0000); change them if yours differ.
// ---------------------------------------------------------------------------
$FORMATS = [
    'gt06' => [
        ['brand' => 'Concox / GT06 protocol', 'model' => 'GT06, GT06N, JM01, WeTrack, GV20, AT4 (and GT06 clones)', 'commands' => [
            'APN,%APNNAME%#',
            'SERVER,1,{HOST},{PORT},0#',
            'GMT,E,6,0#',
            'TIMER,10,300#',
            'RESET#',
        ]],
    ],
    'gps103' => [
        ['brand' => 'Coban', 'model' => 'TK103, TK303, GPS103 (password 123456)', 'commands' => [
            'begin123456',
            'apn123456 %APNNAME%',
            'adminip123456 {HOST} {PORT}',
            'gprs123456',
            'time zone123456 6',
            'fix030s***n123456',
        ]],
    ],
    'h02' => [
        ['brand' => 'SinoTrack / H02 protocol', 'model' => 'ST-901, ST-906, ST-907 (password 0000)', 'commands' => [
            '8030000 %APNNAME%',
            '8040000 {HOST} {PORT}',
            '7100000',
            '8050000 30',
        ]],
    ],
    'teltonika' => [
        ['brand' => 'Teltonika', 'model' => 'FMB / FMC / FMM series (no SMS login)', 'commands' => [
            '  setparam 2001:%APNNAME%;2002:%APNUSERNAME%;2003:%APNPASSWORD%;2004:{HOST};2005:{PORT};2006:0',
        ]],
    ],
    'meitrack' => [
        ['brand' => 'Meitrack', 'model' => 'T333, T366, MVT series (password 0000)', 'commands' => [
            '0000,A21,1,{HOST},{PORT},%APNNAME%,%APNUSERNAME%,%APNPASSWORD%',
        ]],
    ],
    'xexun' => [
        ['brand' => 'Xexun', 'model' => 'TK102, TK103 Xexun (password 123456)', 'commands' => [
            'apn123456 %APNNAME%',
            'adminip123456 {HOST} {PORT}',
            'gprs123456',
            't030s***n123456',
        ]],
    ],
];

$host = opt('host', 'gps.mototrack24.com');

line('');
line('=== 1. Protocols on the tracker server (Setup -> Ports) ==============');
$ports = collect();
try {
    $ports = TrackerPort::orderBy('name')->get(['name', 'port', 'active']);
} catch (Throwable $e) {
    bad('Could not read tracker ports: ' . $e->getMessage());
}
// GPSWox numbering (standard Traccar port + 1000), used only if nothing better is found
$DEFAULT_PORTS = ['gps103' => 6001, 'h02' => 6013, 'meitrack' => 6020, 'gt06' => 6023, 'teltonika' => 6027, 'xexun' => 6006];

// real ports from the Traccar config on this server (<entry key='gt06.port'>6023</entry>)
$traccarPorts = [];
$traccarConf = null;
foreach (['/opt/traccar/conf/traccar.xml', '/opt/traccar/conf/default.xml', '/opt/traccar/setup/default.xml'] as $f) {
    if (!@is_readable($f)) continue;
    $xml = @file_get_contents($f);
    if ($xml && preg_match_all('/key=[\'"]([a-z0-9_]+)\.port[\'"]\s*>\s*(\d+)\s*</i', $xml, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $m) $traccarPorts[strtolower($m[1])] = (int) $m[2];
        $traccarConf = $f;
        break;
    }
}
if ($traccarConf) ok('Read ' . count($traccarPorts) . " protocol ports from $traccarConf");
else warn('Traccar config not readable here (run the script as root, or pass --ports=gt06:6023,...)');
$overrides = [];
foreach (array_filter(explode(',', (string) opt('ports', ''))) as $pair) {
    [$pn, $pp] = array_pad(explode(':', $pair, 2), 2, null);
    if ($pn && ctype_digit((string) $pp)) $overrides[trim($pn)] = (int) $pp;
}

$activePorts = $ports->where('active', 1)->keyBy('name');
info('Active protocols in this portal\'s port table: ' . $activePorts->count() . ' of ' . $ports->count());

// port to use per templated protocol: --ports override > portal table > standard Traccar port
$usePorts = [];
foreach (array_keys($FORMATS) as $p) {
    if (isset($overrides[$p]))         { $usePorts[$p] = [$overrides[$p], 'from --ports']; }
    elseif ($activePorts->has($p))     { $usePorts[$p] = [(int) $activePorts[$p]->port, 'from Setup -> Ports']; }
    elseif (isset($traccarPorts[$p]))  { $usePorts[$p] = [$traccarPorts[$p], 'from Traccar config']; }
    elseif ($ports->isEmpty() && !$traccarPorts) { $usePorts[$p] = [$DEFAULT_PORTS[$p], 'GPSWox default - please verify']; }
}
if ($ports->isEmpty()) {
    info('(The portal port table is empty - ports come from the Traccar config / defaults instead.)');
}
foreach ($usePorts as $p => [$pp, $src]) ok(sprintf('%-10s -> %s:%-6s (%s)', $p, $host, $pp, $src));
foreach (array_keys($FORMATS) as $p) {
    if (!isset($usePorts[$p])) warn(sprintf('%-10s template known, but not active in Setup -> Ports (skipped; add --ports=%s:<port> to include)', $p, $p));
}
$withTemplate = collect(array_keys($usePorts));
$withoutTemplate = $activePorts->keys()->diff(array_keys($FORMATS))->values();
if ($withoutTemplate->count()) {
    info('');
    info('Active protocols WITHOUT an SMS template (' . $withoutTemplate->count() . '): each brand uses its own SMS format,');
    info('so add these by hand in Resources -> GPS device activation using the tracker manual:');
    foreach ($withoutTemplate->chunk(8) as $chunk) {
        info('  ' . $chunk->map(function ($p) use ($activePorts) { return $p . ':' . $activePorts[$p]->port; })->implode(', '));
    }
}

$templatesByProtocol = [];
if (!in_array('--list', $argv, true)) {
    line('');
    line('=== 2. Device activation templates ==================================');
    foreach ($withTemplate as $proto) {
        $port = $usePorts[$proto][0];
        foreach ($FORMATS[$proto] as $tpl) {
            $commands = array_map(function ($c) use ($host, $port) {
                return strtr($c, ['{HOST}' => $host, '{PORT}' => $port]);
            }, $tpl['commands']);
            try {
                $cfg = DeviceConfig::where('brand', $tpl['brand'])->where('model', $tpl['model'])->first();
                $isNew = !$cfg;
                $cfg = $cfg ?: new DeviceConfig();
                $cfg->fill([
                    'brand'    => $tpl['brand'],
                    'model'    => $tpl['model'],
                    'commands' => $commands,
                    'edited'   => 1,
                    'active'   => 1,
                ])->save();
                ok(($isNew ? 'Added   ' : 'Updated ') . "{$tpl['brand']} - {$tpl['model']}  ({$host}:{$port})");
                foreach ($commands as $c) info('    ' . $c);
                $templatesByProtocol[$proto] = $commands;
            } catch (Throwable $e) {
                bad("{$tpl['brand']}: " . $e->getMessage());
            }
        }
    }
    info('Always check the commands against your tracker\'s manual/firmware before sending to many devices.');
}

line('');
line('=== 3. APN configuration (Bangladesh operators) ======================');
$apns = [
    ['name' => 'Grameenphone', 'apn_name' => 'gpinternet'],
    ['name' => 'Robi / Airtel', 'apn_name' => 'internet'],
    ['name' => 'Banglalink',   'apn_name' => 'blweb'],
];
foreach ($apns as $a) {
    try {
        $row = ApnConfig::where('name', $a['name'])->first();
        if ($row) {
            info("exists: {$row->name} ({$row->apn_name})");
            continue;
        }
        ApnConfig::create($a + ['apn_username' => '', 'apn_password' => '', 'edited' => 1, 'active' => 1]);
        ok("added: {$a['name']} ({$a['apn_name']})");
    } catch (Throwable $e) {
        bad("{$a['name']}: " . $e->getMessage());
    }
}
info('Check these APN names with each operator; edit them in Resources -> APN configuration if needed.');

line('');
line('=== 4. SMS gateway =================================================');
$gw = settings('sms_gateway') ?: [];
$method = $gw['request_method'] ?? null;
$useAsSystem = !empty($gw['use_as_system_gateway']);
if (!empty($gw['enabled'])) ok('Server SMS gateway: ENABLED'); else warn('Server SMS gateway: disabled (Setup -> SMS gateway)');
info('Method: ' . ($method ?: '-'));
info('URL:    ' . (!empty($gw['sms_gateway_url']) ? maskUrl($gw['sms_gateway_url']) : '-'));
info('Use as system gateway: ' . ($useAsSystem ? 'yes' : 'no'));

$gwUrl = $gw['sms_gateway_url'] ?? '';
if (in_array($method, ['get', 'post']) && $gwUrl) {
    if (strpos($gwUrl, '%NUMBER%') === false) bad('Gateway URL has no %NUMBER% placeholder');
    else ok('%NUMBER% placeholder present');
    if ($method === 'get' && strpos($gwUrl, '%MESSAGE%') === false) bad('Gateway URL has no %MESSAGE% placeholder');
    elseif ($method === 'get') ok('%MESSAGE% placeholder present');
}

if (!$useAsSystem) {
    warn('"Use as system gateway" is OFF: device activation will use the SMS gateway of the user who clicks Configure');
    info('(My account -> SMS gateway). Turn it ON in Setup -> SMS gateway to use this server gateway for everyone.');
}

$admin = User::where('group_id', 1)->orderBy('id')->first();
$sender = null;
try {
    $sender = (new SMSGatewayManager())->loadSender($admin, $useAsSystem ? ['request_method' => 'system'] : null);
    ok('Gateway loads for ' . $admin->email . ' (' . get_class($sender) . ')');
} catch (Throwable $e) {
    bad('Gateway can not be loaded for ' . ($admin->email ?? 'admin') . ': ' . strip_tags($e->getMessage()));
}

line('');
line('=== 5. Queue (sends the setup SMS in the background) ================');
$queue = config('queue.default');
info("Queue driver: $queue");
if ($queue === 'sync') {
    ok('sync driver: commands are sent immediately when you click Configure');
} else {
    try {
        $waiting = DB::table('jobs')->where('queue', 'send')->count();
        info("Jobs waiting on the 'send' queue: $waiting");
        if ($waiting > 0) warn("Jobs are waiting - make sure a worker runs: php artisan queue:work --queue=send,default");
    } catch (Throwable $e) {
        info('(could not read the jobs table - fine for redis queues)');
    }
    warn("A queue worker must process the 'send' queue (supervisor), otherwise the SMS are never sent.");
}

// ---- optional: test SMS -------------------------------------------------
$testTo = opt('test-sms');
if ($testTo) {
    line('');
    line("=== 6. Test SMS to $testTo ==========================================");
    if ($method === 'get' && $gwUrl) {
        // call the gateway directly so its response is visible
        $url = strtr($gwUrl, [
            '%NUMBER%' => rawurlencode($testTo),
            '%MESSAGE%' => urlencode('MotoTrack SMS gateway test ' . date('H:i')),
            '%TIMESTAMP%' => time(),
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
        if (!empty($gw['authentication'])) curl_setopt($ch, CURLOPT_USERPWD, ($gw['username'] ?? '') . ':' . ($gw['password'] ?? ''));
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($err) bad("Request failed: $err");
        else ($code >= 200 && $code < 300 ? ok("HTTP $code") : bad("HTTP $code"));
        info('Gateway response: ' . mb_substr(trim((string) $body), 0, 300));
    } elseif ($sender) {
        try {
            $res = $sender->send($testTo, 'MotoTrack SMS gateway test ' . date('H:i'));
            ok('Sent through ' . get_class($sender));
            if ($res) info('Response: ' . (is_scalar($res) ? mb_substr((string) $res, 0, 300) : json_encode($res)));
        } catch (Throwable $e) {
            bad('Send failed: ' . strip_tags($e->getMessage()));
        }
    } else {
        bad('No working gateway - fix section 4 first.');
    }
    info('Check that the phone received the SMS.');
}

// ---- optional: configure one tracker now ---------------------------------
$imei = opt('configure');
if ($imei) {
    line('');
    line("=== 7. Configure tracker $imei ======================================");
    $device = Device::where('imei', $imei)->first();
    $apnName = opt('apn');
    if (!$device) {
        bad('Device not found');
    } elseif (empty($device->sim_number) && !opt('sim')) {
        bad("Device {$device->name} has no SIM number - add it in the device edit form, or pass --sim=8801XXXXXXXXX");
    } elseif (!$apnName) {
        bad('Add --apn=<apn name>, e.g. --apn=gpinternet');
    } elseif (!$sender) {
        bad('No working gateway - fix section 4 first.');
    } else {
        $proto = opt('protocol') ?: ($device->traccar->protocol ?? null);
        $commands = $proto ? ($templatesByProtocol[$proto] ?? null) : null;
        if (!$commands) {
            bad('No template for protocol "' . ($proto ?: 'unknown') . '". Add --protocol=' . implode('|', array_keys($templatesByProtocol)));
            line('');
            exit;
        }
        info("Protocol: $proto");
        $sim = opt('sim') ?: $device->sim_number;
        $apnRow = ApnConfig::where('apn_name', $apnName)->first();
        $vars = [
            '%APNNAME%'     => $apnName,
            '%APNUSERNAME%' => $apnRow->apn_username ?? '',
            '%APNPASSWORD%' => $apnRow->apn_password ?? '',
        ];
        foreach ($commands as $c) {
            $sms = strtr($c, $vars);
            try {
                $sender->send($sim, $sms);
                ok("$sim  <-  $sms");
            } catch (Throwable $e) {
                bad("$sms : " . strip_tags($e->getMessage()));
            }
            sleep(5);
        }
        info('Wait 1-2 minutes, then check the device: php device_check.php ' . $imei);
    }
}

line('');
line('Done. Delete this file when you no longer need it.');
