<?php
/**
 * MotoTrack - GPS device diagnostic (read-only, changes nothing)
 *
 * Shows whether a tracker is sending data, which parameters it sends, whether ignition
 * is detected, which alerts are attached and which events it created.
 *
 * Usage (on the server, from /var/www/mototrack):
 *   sudo -u www-data php device_check.php 868000000000000          # by IMEI
 *   sudo -u www-data php device_check.php 125                      # by device id
 *   sudo -u www-data php device_check.php 868000000000000 --watch  # live: new data every 3 s
 *                                                                  # (turn the key on/off while watching)
 */

use Tobuli\Entities\Device;
use Tobuli\Entities\Event;

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$arg   = $argv[1] ?? null;
$watch = in_array('--watch', $argv, true);

if (!$arg) {
    exit("Usage: php device_check.php <IMEI or device id> [--watch]\n");
}

function line($t = '') { echo $t . PHP_EOL; }
function ok($t)        { line("  [OK]   $t"); }
function bad($t)       { line("  [FAIL] $t"); }
function warn($t)      { line("  [!]    $t"); }
function info($t)      { line("         $t"); }

function ago($time)
{
    if (empty($time) || strpos((string) $time, '0000') === 0) return 'never';
    $s = time() - strtotime($time);
    if ($s < 0)    return "$time (in the future - check the device clock/timezone)";
    if ($s < 120)  return "$time ({$s} s ago)";
    if ($s < 7200) return "$time (" . round($s / 60) . " min ago)";
    return "$time (" . round($s / 3600, 1) . " h ago)";
}

$device = Device::with(['traccar', 'sensors', 'users'])
    ->where('imei', $arg)
    ->orWhere('id', ctype_digit($arg) && strlen($arg) < 10 ? (int) $arg : 0)
    ->first();

if (!$device) {
    exit("Device '$arg' not found (use the IMEI or the device id)\n");
}

$owner = $device->users->first();
if ($owner) setActingUser($owner);

// parameter names trackers commonly use for ignition / ACC
const IGNITION_KEYS = ['ignition', 'acc', 'io1', 'io239', 'in1', 'di1', 'input', 'status', 'motion', 'charge', 'power', 'alarm', 'event'];

// ------------------------------------------------------------ 1. device
line("1) Device");
info("#{$device->id} \"{$device->name}\"  IMEI {$device->imei}");
info('Users: ' . ($device->users->pluck('email')->implode(', ') ?: '-'));

$device->active ? ok('Device is active') : bad('Device is DISABLED - no alerts are checked');
$device->isExpired() ? bad('Device is EXPIRED - no alerts are checked') : ok('Device is not expired');

if (!$device->users->count()) {
    bad('No user attached - nobody can receive its notifications');
}

$traccar = $device->traccar;

if (!$traccar) {
    bad('No tracking record (traccar device) - the tracker has never connected');
    exit(1);
}

// ------------------------------------------------------------ 2. data
line();
line('2) Is the tracker sending data?');
info('Protocol:        ' . ($traccar->protocol ?: '-'));
info('Last data (server time): ' . ago($traccar->server_time));
info('Last GPS time (device):  ' . ago($traccar->time));
info('Speed now: ' . $device->getSpeed() . ' km/h');

$serverAge = $traccar->server_time ? time() - strtotime($traccar->server_time) : PHP_INT_MAX;

if ($serverAge < 300) {
    ok('Tracker is online and sending data');
} else {
    bad('Tracker has NOT sent data in the last 5 minutes - check SIM/data balance, APN, server IP/port on the tracker');
}

// ------------------------------------------------------------ 3. parameters
line();
line('3) Latest parameters sent by the tracker');

$params = $device->getParameters();

if (empty($params)) {
    bad('No parameters in the last message');
} else {
    foreach ($params as $key => $value) {
        $mark = in_array(strtolower($key), IGNITION_KEYS, true) ? '  <-- possible ignition/ACC' : '';
        info(str_pad($key, 22) . ' = ' . (is_scalar($value) ? var_export($value, true) : json_encode($value)) . $mark);
    }
}

// ------------------------------------------------------------ 4. ignition detection
line();
line('4) Ignition / engine detection');

$detect = $device->engine_hours == 'engine_hours' ? $device->detect_engine : $device->engine_hours;
info('Detect engine by: ' . ($detect ?: '-'));

$sensor = $device->getEngineSensor();

if (!$sensor) {
    bad('No engine/ignition sensor is used for this device -> Ignition On/Off alerts can NEVER fire');
    info('Fix: Edit device -> Sensors -> add sensor type "Ignition" (or "ACC"/"Engine"),');
    info('     parameter = the ignition key from section 3 (e.g. ignition / acc / io239 / in1),');
    info('     then Edit device -> "Detect engine ON/OFF by" = that sensor.');
} else {
    ok("Engine sensor: \"{$sensor->name}\" (type {$sensor->type}), parameter \"{$sensor->tag_name}\"");
    info("ON when:  {$sensor->on_type} {$sensor->on_tag_value}    OFF when: {$sensor->off_type} {$sensor->off_tag_value}");

    $tag = $sensor->tag_name;
    $hasTag = is_array($params) && array_key_exists($tag, $params);

    $hasTag
        ? ok("Tracker sends \"{$tag}\" = " . var_export($params[$tag], true))
        : bad("Tracker does NOT send \"{$tag}\" - the sensor uses the wrong parameter (pick one from section 3)");

    try {
        $value = $sensor->getValuePosition($device->positionTraccar());
        info('Sensor value now: ' . var_export($value, true) . ' -> engine ' . (is_null($value) ? 'UNKNOWN' : ($value ? 'ON' : 'OFF')));
        if (is_null($value)) warn('Value is unknown - check the ON/OFF values of the sensor');
    } catch (\Throwable $e) {
        warn('Could not read sensor value: ' . $e->getMessage());
    }
}

info('Engine last ON:  ' . ago($traccar->engine_on_at ?? null));
info('Engine last OFF: ' . ago($traccar->engine_off_at ?? null));

// ------------------------------------------------------------ 5. alerts
line();
line('5) Alerts attached to this device');

$alerts = \DB::table('alerts')
    ->join('alert_device', 'alert_device.alert_id', '=', 'alerts.id')
    ->join('user_device_pivot', function ($join) {
        $join->on('user_device_pivot.device_id', '=', 'alert_device.device_id')
             ->on('user_device_pivot.user_id', '=', 'alerts.user_id');
    })
    ->join('users', 'users.id', '=', 'alerts.user_id')
    ->where('alert_device.device_id', $device->id)
    ->orderBy('alerts.type')
    ->get(['alerts.id', 'alerts.name', 'alerts.type', 'alerts.active', 'alerts.notifications', 'users.email', 'alert_device.fired_at']);

if ($alerts->isEmpty()) {
    bad('No alerts attached - run: php artisan db:seed --class=AlertsTableSeeder --force');
}

$hasIgnition = false;

foreach ($alerts as $a) {
    $n    = json_decode($a->notifications, true) ?: [];
    $push = !empty($n['push']['active']);
    $txt  = "#{$a->id} {$a->name} ({$a->type}) user {$a->email} | push " . ($push ? 'ON' : 'OFF') . ' | last fired ' . ago($a->fired_at);

    if ($a->type === 'ignition' && $a->active) $hasIgnition = true;

    if (!$a->active)  warn("$txt  -> alert is switched OFF");
    elseif (!$push)   warn("$txt  -> push is OFF");
    else              ok($txt);
}

if ($alerts->isNotEmpty() && !$hasIgnition) {
    bad('No active "ignition" alert on this device');
}

// ------------------------------------------------------------ 6. events
line();
line('6) Events (notifications) created for this device in the last 24 h');

$events = Event::where('device_id', $device->id)
    ->where('created_at', '>=', date('Y-m-d H:i:s', time() - 86400))
    ->orderBy('id', 'desc')
    ->take(15)
    ->get(['id', 'user_id', 'type', 'message', 'time', 'created_at', 'additional', 'alert_id', 'silent']);

if ($events->isEmpty()) {
    warn('No events in the last 24 h - alerts did not fire for this device');
} else {
    foreach ($events as $e) {
        info("#{$e->id} {$e->created_at}  {$e->type}  " . ($e->silent ? '(silent) ' : '') . strip_tags((string) $e->message));
    }
}

// ------------------------------------------------------------ 7. history + watch
line();
line('7) Last positions (newest first)' . ($watch ? ' - watching, turn the key ON/OFF now (Ctrl+C to stop)' : ''));

$tag = $sensor->tag_name ?? null;

$printPosition = function ($p) use ($tag, $sensor) {
    $params = $p->parameters ?: [];
    $ign = [];

    foreach ($params as $k => $v) {
        if (in_array(strtolower($k), IGNITION_KEYS, true) || $k === $tag) {
            $ign[] = "$k=" . (is_scalar($v) ? var_export($v, true) : json_encode($v));
        }
    }

    $engine = '';
    if ($sensor) {
        try {
            $val = $sensor->getValuePosition($p);
            $engine = ' engine=' . (is_null($val) ? '?' : ($val ? 'ON' : 'OFF'));
        } catch (\Throwable $e) {}
    }

    info("{$p->time}  speed " . round($p->speed) . "{$engine}  " . implode(' ', $ign));
};

try {
    $positions = $traccar->positions()->orderBy('time', 'desc')->take(10)->get();

    if ($positions->isEmpty()) warn('No stored positions');

    foreach ($positions as $p) $printPosition($p);

    if ($watch) {
        $lastId = $positions->max('id') ?: 0;

        while (true) {
            sleep(3);

            $new = $traccar->positions()->where('id', '>', $lastId)->orderBy('id')->get();

            foreach ($new as $p) {
                $printPosition($p);
                $lastId = max($lastId, $p->id);
            }

            $newEvents = Event::where('device_id', $device->id)
                ->where('created_at', '>=', date('Y-m-d H:i:s', time() - 4))
                ->get(['type', 'message', 'created_at']);

            foreach ($newEvents as $e) {
                line("  >>> EVENT {$e->created_at} {$e->type} " . strip_tags((string) $e->message));
            }
        }
    }
} catch (\Throwable $e) {
    warn('Could not read positions: ' . $e->getMessage());
}
