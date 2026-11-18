<?php namespace App\Console\Commands;

use Illuminate\Console\Command;
use Tobuli\Entities\Device;
use Tobuli\Entities\User;
use Tobuli\Services\FcmService;

/**
 * MotoTrack: sends one test alert push to a user's phones, built like the real one, to check every call alert on a
 * phone by hand (app closed, phone locked, the switch in Alarm settings on / off).
 *
 *   php artisan alerts:test_call --user=12 --type=power_cut --device=345
 *   php artisan alerts:test_call --user=12 --type=all --device=345     (every kind, 40 s apart)
 *
 * Kinds: power_cut, zone_in, zone_out, bill_before, bill_today, bill_after, plain (a normal alert, must NOT ring),
 * old_power_cut (happened 1 hour ago, must NOT ring, only shows as a notification).
 * Nothing is saved: no event, no alert history, no other user gets it.
 */
class TestCallAlertCommand extends Command
{
    protected $signature = 'alerts:test_call {--user= : user id whose phones get it} {--type=power_cut}
        {--device= : vehicle shown on the call screen (any of the user\'s vehicles when left out)}
        {--gap=40 : seconds between the kinds with --type=all}';

    protected $description = 'Test push for each app call alert (power cut, geofence in / out, due bill)';

    const KINDS = ['power_cut', 'zone_in', 'zone_out', 'bill_before', 'bill_today', 'bill_after', 'plain', 'old_power_cut'];

    public function handle(FcmService $fcm)
    {
        $user = User::with('fcmTokens')->find((int) $this->option('user'));
        if (!$user) {
            $this->error('Unknown user. Use --user=<id>.');
            return 1;
        }
        if ($user->fcmTokens->isEmpty()) {
            $this->error("User #{$user->id} {$user->email} is not logged in to the app on any phone.");
            return 1;
        }

        $device = $this->option('device')
            ? Device::find((int) $this->option('device'))
            : $user->devices()->first();
        $name = $device ? trim((string) $device->name) : 'Test vehicle';
        $plate = $device ? trim((string) ($device->plate_number ?? '')) : '';

        $type = (string) $this->option('type');
        $kinds = $type === 'all' ? self::KINDS : [$type];
        if (array_diff($kinds, self::KINDS)) {
            $this->error('Unknown --type. Use one of: all, ' . implode(', ', self::KINDS));
            return 1;
        }

        foreach ($kinds as $index => $kind) {
            if ($index > 0) {
                $this->line("Waiting {$this->option('gap')} s (answer or end the last call)...");
                sleep(max(5, (int) $this->option('gap')));
            }
            [$title, $body, $data] = $this->build($kind, $device, $name, $plate);
            $fcm->send($user, $title, $body, $data);
            $this->info("Sent {$kind} to {$user->fcmTokens->count()} phone(s): \"{$title}\" -> " . $this->expect($kind));
        }

        return 0;
    }

    private function build(string $kind, ?Device $device, string $name, string $plate): array
    {
        $now = time();
        $tag = 'mt-test-' . $kind . '-' . $now;
        $base = [
            'device_id' => (string) ($device->id ?? ''),
            'vehicle_name' => $name,
            'plate_number' => $plate,
            'notification_tag' => $tag,
        ];
        $eventTime = function ($at) {
            return date('Y-m-d\TH:i:sP', $at);
        };

        switch ($kind) {
            case 'power_cut':
            case 'old_power_cut':
                $at = $kind === 'old_power_cut' ? $now - 3600 : $now;
                $title = "{$name} Power cut";
                $body = 'TEST power cut alert';
                $data = $base + ['type' => 'custom', 'message' => 'Power cut', 'event_time' => $eventTime($at)];
                // the server marks only a fresh one (an old one is a plain notification); the app checks the time too
                if ($kind === 'power_cut') {
                    $data += ['call_alert' => '1', 'data_only' => '1', 'body' => $body];
                }
                return [$title, $body, $data];
            case 'zone_in':
            case 'zone_out':
                $word = $kind === 'zone_in' ? 'Zone in' : 'Zone out';
                $title = "{$name} {$word} (Test geofence)";
                $body = "TEST {$word} alert";
                return [$title, $body, $base + [
                    'type' => $kind, 'message' => "{$word} (Test geofence)", 'event_time' => $eventTime($now),
                    'call_alert' => '1', 'data_only' => '1', 'body' => $body,
                ]];
            case 'bill_before':
            case 'bill_today':
            case 'bill_after':
                $words = ['bill_before' => ['bill due in 2 days', 'Your bill is due in 2 days. Please renew to keep tracking.'],
                    'bill_today' => ['bill due today', 'Your bill is due today. Please pay now.'],
                    'bill_after' => ['bill overdue', 'Your bill is overdue. Please pay immediately.']][$kind];
                return ["{$name} {$words[0]}", $words[1], $base + [
                    'type' => $kind, 'message' => $words[1], 'bill_call' => '1', 'data_only' => '1', // as the real one
                ]];
            default: // plain
                $title = "{$name} Ignition on";
                $body = 'TEST normal alert';
                return [$title, $body, $base + ['type' => 'ignition_on', 'message' => 'Ignition on', 'event_time' => $eventTime($now)]];
        }
    }

    private function expect(string $kind): string
    {
        switch ($kind) {
            case 'plain':
                return 'expect: a normal notification, NO call';
            case 'old_power_cut':
                return 'expect: a normal notification, NO call (it is 1 hour old)';
            case 'power_cut':
                return 'expect: call, power cut recording';
            case 'zone_in':
                return 'expect: call, geofence ENTER recording';
            case 'zone_out':
                return 'expect: call, geofence LEAVE recording';
            default:
                return 'expect: call, the bill message read out';
        }
    }
}
