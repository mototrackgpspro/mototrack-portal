<?php
/**
 * MotoTrack - GT06 device activation setup + SMS gateway check
 *
 * 1. Adds / updates the "Concox GT06" template in Resources -> GPS device activation
 *    (commands point the tracker to gps.mototrack24.com on the GT06 port).
 * 2. Adds the Bangladesh operators to Resources -> APN configuration (if missing).
 * 3. Checks the SMS gateway setup and the queue that sends the commands.
 * 4. Optional: sends one test SMS, or configures one tracker right now.
 *
 * Usage (on the server, from /var/www/mototrack):
 *   sudo -u www-data php gt06_setup.php                          # template + APNs + gateway check
 *   sudo -u www-data php gt06_setup.php --test-sms=01XXXXXXXXX   # + send a test SMS to that number
 *   sudo -u www-data php gt06_setup.php --configure=IMEI --apn=gpinternet
 *                                                                # + send the GT06 setup SMS to that tracker's SIM now
 * Options:
 *   --host=gps.mototrack24.com   tracker server host (default gps.mototrack24.com)
 *   --port=5023                  override the GT06 port (default: from Setup -> Ports, else 5023)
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

line('');
line('=== 1. GT06 port =====================================================');
$port = opt('port');
if (!$port) {
    try {
        $tp = TrackerPort::where('name', 'gt06')->first();
        if ($tp) {
            $port = $tp->port;
            ok("GT06 port from Setup -> Ports: {$tp->port}" . ($tp->active ? '' : '  (NOTE: this port is marked INACTIVE)'));
            if (!$tp->active) warn('Activate the gt06 port in Setup -> Ports, otherwise GT06 trackers cannot connect.');
        }
    } catch (Throwable $e) {
        warn('Could not read tracker ports: ' . $e->getMessage());
    }
}
if (!$port) {
    $port = 5023;
    warn("gt06 not found in Setup -> Ports - using the default GT06 port $port");
}
info("Trackers will be pointed to  $host : $port");

line('');
line('=== 2. Device activation template (Concox GT06) =====================');
$commands = [
    'APN,%APNNAME%,%APNUSERNAME%,%APNPASSWORD%#',   // mobile data (filled from APN configuration)
    "SERVER,1,$host,$port,0#",                     // send data to the tracker server (domain, TCP)
    'GMT,E,6,0#',                                   // Bangladesh time (UTC+6)
    'TIMER,10,300#',                                // report every 10 s moving / 300 s parked
    'RESET#',                                       // restart so the new settings are used
];
try {
    $cfg = DeviceConfig::where('brand', 'Concox')->where('model', 'GT06')->first();
    $isNew = !$cfg;
    $cfg = $cfg ?: new DeviceConfig();
    $cfg->fill([
        'brand'    => 'Concox',
        'model'    => 'GT06',
        'commands' => $commands,
        'edited'   => 1,
        'active'   => 1,
    ])->save();
    ok(($isNew ? 'Added' : 'Updated') . " template \"Concox GT06\" (id {$cfg->id}) with commands:");
    foreach ($commands as $c) info($c);
} catch (Throwable $e) {
    bad('Could not save the template: ' . $e->getMessage());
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
    } elseif (empty($device->sim_number)) {
        bad("Device {$device->name} has no SIM number - add it in the device edit form first");
    } elseif (!$apnName) {
        bad('Add --apn=<apn name>, e.g. --apn=gpinternet');
    } elseif (!$sender) {
        bad('No working gateway - fix section 4 first.');
    } else {
        $apnRow = ApnConfig::where('apn_name', $apnName)->first();
        $vars = [
            '%APNNAME%'     => $apnName,
            '%APNUSERNAME%' => $apnRow->apn_username ?? '',
            '%APNPASSWORD%' => $apnRow->apn_password ?? '',
        ];
        foreach ($commands as $c) {
            $sms = strtr($c, $vars);
            $sms = str_replace(',,#', '#', str_replace(',,,', ',', $sms));   // "APN,gpinternet,,#" -> "APN,gpinternet#"
            try {
                $sender->send($device->sim_number, $sms);
                ok("{$device->sim_number}  <-  $sms");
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
