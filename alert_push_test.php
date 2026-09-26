<?php
/**
 * MotoTrack - alert push notification tester
 *
 * Sends one TEST notification for every active alert of a user, through the normal
 * pipeline: event -> send queue -> events:check -> Firebase -> phone / browser.
 * The test notifications also appear in /api/notifications and the web Events list.
 *
 * Usage (on the server, from /var/www/mototrack):
 *   sudo -u www-data php alert_push_test.php user@email.com               # check setup + test all alerts
 *   sudo -u www-data php alert_push_test.php user@email.com --device=125  # use this device
 *   sudo -u www-data php alert_push_test.php user@email.com --only=ignition,custom
 *   sudo -u www-data php alert_push_test.php user@email.com --direct      # only a direct Firebase test push
 *   sudo -u www-data php alert_push_test.php user@email.com --cleanup     # delete the test notifications
 *
 * It does not change alerts, devices or their "fired" state, so real alerts are not affected.
 */

use Illuminate\Support\Arr;
use Tobuli\Entities\Alert;
use Tobuli\Entities\Device;
use Tobuli\Entities\Event;
use Tobuli\Entities\SendQueue;
use Tobuli\Entities\User;
use Tobuli\Helpers\FirebaseConfig;
use Tobuli\Services\FcmService;

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const TEST_MARK = 'mt_push_test';

// ---------------------------------------------------------------- args
$email = $argv[1] ?? null;
$opts  = [];

foreach (array_slice($argv, 2) as $arg) {
    if (preg_match('/^--([a-z]+)(?:=(.*))?$/', $arg, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    }
}

if (!$email || str_starts_with($email, '--')) {
    exit("Usage: php alert_push_test.php user@email.com [--device=ID] [--only=type1,type2] [--direct] [--cleanup]\n");
}

$user = User::where('email', $email)->first();

if (!$user) {
    exit("User {$email} not found\n");
}

setActingUser($user);

function line($text = '')   { echo $text . PHP_EOL; }
function ok($text)          { line("  [OK]   " . $text); }
function bad($text)         { line("  [FAIL] " . $text); }
function info($text)        { line("  [..]   " . $text); }

// ---------------------------------------------------------------- cleanup
if (isset($opts['cleanup'])) {
    $deleted = Event::where('user_id', $user->id)
        ->where('additional', 'like', '%"' . TEST_MARK . '"%')
        ->delete();

    line("Deleted {$deleted} test notifications of {$email}.");
    exit(0);
}

// ---------------------------------------------------------------- 1. setup check
line("1) Setup check for {$email} (user #{$user->id})");

$firebase = new FirebaseConfig();
$setupOk  = true;

if ($firebase->isCustomConfig()) {
    ok('Firebase key found: ' . $firebase->getConfigPath());
} else {
    bad('Firebase key missing: ' . $firebase->getConfigPath());
    if (config('fcm.http.sender_id')) {
        bad('FCM_SENDER_ID is set, so every push is silently skipped until the key file is uploaded');
    }
    $setupOk = false;
}

$tokens = $user->fcmTokens()->count();
$tokens
    ? ok("{$tokens} phone/browser token(s) registered")
    : bad('No FCM token for this user - log in on the app (it must call POST /api/fcm_token)');
$setupOk = $setupOk && $tokens > 0;

foreach (['events:check' => 'sends the pushes', 'alerts:check' => 'fires idle / stop / offline alerts'] as $proc => $why) {
    $running = trim((string) @shell_exec('pgrep -f ' . escapeshellarg("artisan {$proc}") . ' 2>/dev/null'));
    $running ? ok("{$proc} is running ({$why})") : bad("{$proc} is NOT running ({$why})");
    if ($proc === 'events:check' && !$running) $setupOk = false;
}

line();

// ---------------------------------------------------------------- 2. direct push
line('2) Direct Firebase test push');

if (!$tokens) {
    bad('skipped - no tokens');
} else {
    try {
        (new FcmService())->send($user, 'MotoTrack test', 'Direct test push - ' . date('H:i:s'));

        $firebase->isCustomConfig()
            ? ok('sent to Firebase without errors - check the phone/browser now')
            : bad('nothing was sent (Firebase key missing)');
    } catch (\GuzzleHttp\Exception\RequestException $e) {
        $body = $e->hasResponse() ? (string) $e->getResponse()->getBody() : '';
        bad('Firebase error: ' . $e->getMessage());
        if ($body) line('         ' . $body);
    } catch (\Throwable $e) {
        bad(get_class($e) . ': ' . $e->getMessage());
    }
}

line();

if (isset($opts['direct'])) {
    exit(0);
}

// ---------------------------------------------------------------- 3. per-alert test
line('3) Test notification for each active alert');

$only = isset($opts['only']) && $opts['only'] !== true
    ? array_filter(array_map('trim', explode(',', $opts['only'])))
    : [];

$alerts = Alert::with(['events_custom', 'geofences'])
    ->where('user_id', $user->id)
    ->where('active', 1)
    ->when($only, fn ($q) => $q->whereIn('type', $only))
    ->orderBy('id')
    ->get();

if ($alerts->isEmpty()) {
    bad('No active alerts for this user. Run: php artisan db:seed --class=AlertsTableSeeder --force');
    exit(1);
}

$userDeviceIds = $user->devices()->pluck('devices.id')->all();

$events = [];
$sent   = 0;

foreach ($alerts as $alert) {
    $label = "#{$alert->id} {$alert->name} ({$alert->type})";

    $attachedIds = \DB::table('alert_device')->where('alert_id', $alert->id)->pluck('device_id')->all();
    $attachedIds = array_values(array_intersect($attachedIds, $userDeviceIds));

    if (empty($attachedIds)) {
        bad("{$label}: no device attached - it can never fire");
        continue;
    }

    $deviceId = isset($opts['device']) ? (int) $opts['device'] : $attachedIds[0];

    if (!in_array($deviceId, $attachedIds)) {
        bad("{$label}: device #{$deviceId} is not attached to this alert");
        continue;
    }

    $channels = $alert->channels;

    if (empty($channels['push'])) {
        bad("{$label}: push is OFF on this alert - turn on 'Push notification'");
        continue;
    }

    $device = Device::with('traccar')->find($deviceId);
    $event  = buildTestEvent($alert, $device);

    if (!$event) {
        bad("{$label}: skipped (needs a geofence attached to test)");
        continue;
    }

    $event->channels = ['push' => true]; // test push only - no SMS / email / webhook / commands
    $events[] = $event;

    $note = in_array($alert->type, ['idle_duration', 'poi_idle_duration'])
        ? ' (idle pushes are only sent while the engine is ON and speed is 0)'
        : '';

    ok("{$label}: queued for device \"{$device->name}\"{$note}");
    $sent++;
}

if ($events) {
    $now = \Carbon::now();

    foreach ($events as $event) {
        $event->setCreatedAt($now);
        $event->setUpdatedAt($now);
    }

    Event::insert(array_map(fn (Event $e) => $e->toArrayMassInsert(), $events));

    SendQueue::insert(array_map(function (Event $event) {
        return (new SendQueue([
            'user_id'  => $event->user_id,
            'type'     => $event->type,
            'data'     => $event,
            'channels' => $event->channels,
            'sender'   => null,
        ]))->toArrayMassInsert();
    }, $events));
}

line();
line("{$sent} test notification(s) queued.");
line();
line('What to check now:');
line('  - phone/browser: one push per queued alert within a few seconds');
line('  - GET /api/notifications?user_api_hash=... shows them (newest first)');
line('  - nothing arrives? run:  sudo -u www-data php artisan events:check 1   (prints Firebase errors)');
line('  - remove the test entries:  sudo -u www-data php alert_push_test.php ' . $email . ' --cleanup');

if (!$setupOk) {
    line();
    line('NOTE: the setup check above has failures - pushes will not arrive until they are fixed.');
}

// ---------------------------------------------------------------- helpers
function buildTestEvent(Alert $alert, Device $device): ?Event
{
    $lat = $lng = $speed = $altitude = $course = 0;
    $time = date('Y-m-d H:i:s');

    try {
        if ($position = $device->positionTraccar()) {
            $lat      = $position->latitude;
            $lng      = $position->longitude;
            $speed    = $position->speed;
            $altitude = $position->altitude;
            $course   = $position->course;
        }
    } catch (\Throwable $e) {}

    $event = new Event([
        'user_id'     => $alert->user_id,
        'alert_id'    => $alert->id,
        'device_id'   => $device->id,
        'geofence_id' => null,
        'poi_id'      => null,
        'latitude'    => $lat,
        'longitude'   => $lng,
        'speed'       => $speed,
        'altitude'    => $altitude,
        'course'      => $course,
        'time'        => $time,
        'message'     => '',
        'silent'      => null,
    ]);

    $event->setAdditional(TEST_MARK, 1);

    switch ($alert->type) {
        case 'ignition':
            $state = (int) $alert->state;
            $event->type = $state === 2 ? Event::TYPE_IGNITION_OFF : Event::TYPE_IGNITION_ON;
            break;
        case 'overspeed':
            $event->type = Event::TYPE_OVERSPEED;
            $event->setAdditional('overspeed_speed', $alert->getOverspeed());
            break;
        case 'stop_duration':
            $event->type = Event::TYPE_STOP_DURATION;
            $event->setAdditional('stop_duration', $alert->stop_duration);
            break;
        case 'offline_duration':
            $event->type = Event::TYPE_OFFLINE_DURATION;
            $event->setAdditional('offline_duration', $alert->offline_duration);
            break;
        case 'idle_duration':
            $event->type = Event::TYPE_IDLE_DURATION;
            $event->setAdditional('idle_duration', $alert->idle_duration);
            break;
        case 'move_duration':
            $event->type = Event::TYPE_MOVE_DURATION;
            $event->setAdditional('move_duration', $alert->move_duration);
            break;
        case 'ignition_duration':
            $event->type = Event::TYPE_IGNITION_DURATION;
            $event->setAdditional('ignition_duration', $alert->ignition_duration);
            break;
        case 'time_duration':
            $event->type = Event::TYPE_TIME_DURATION;
            $event->setAdditional('time_duration', $alert->time_duration);
            break;
        case 'sos':
            $event->type = Event::TYPE_SOS;
            $event->message = 'SOS';
            break;
        case 'move_start':
            $event->type = Event::TYPE_MOVE_START;
            break;
        case 'unplugged':
            $event->type = Event::TYPE_UNPLUGGED;
            break;
        case 'distance':
            $event->type = Event::TYPE_DISTANCE;
            $event->setAdditional('distance', $alert->getDistance());
            $event->setAdditional('limit', $alert->getDistance());
            break;
        case 'geofence_in':
        case 'geofence_out':
        case 'geofence_inout':
            $geofence = $alert->geofences->first();
            if (!$geofence) {
                return null;
            }
            $event->type = $alert->type === 'geofence_out' ? Event::TYPE_ZONE_OUT : Event::TYPE_ZONE_IN;
            $event->geofence_id = $geofence->id;
            $event->setAdditional('geofence', $geofence->name);
            break;
        case 'custom':
            $event->type = Event::TYPE_CUSTOM;
            $event->message = '[TEST] ' . (optional($alert->events_custom->first())->message ?: $alert->name);
            break;
        default:
            $event->type = Event::TYPE_CUSTOM;
            $event->message = '[TEST] ' . $alert->name;
    }

    return $event;
}
