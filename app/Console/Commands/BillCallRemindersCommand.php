<?php namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tobuli\Entities\Device;
use Tobuli\Helpers\SMS\CustomerSmsRecipients;
use Tobuli\Services\FcmService;

/**
 * Due bill reminder calls in the MotoTrack app (6 PM and 9 PM Bangladesh time, see Kernel):
 *  - 1 day before the bill day: 1 call (6 PM)
 *  - on the bill day and after it: 2 calls a day (6 PM and 9 PM)
 *
 * ONE call per customer account at each of these times, not one per device: all of the account's devices that are due
 * are covered by the same call (a customer with 80 devices of which 10 expire today gets one call for those 10).
 * The app rings like an incoming call (same screen as the power cut call alert) and plays one of three recorded
 * messages:
 *  - bill_today:  the expiry date is today
 *  - bill_after:  1, 2 and 3 days after the expiry date (still unpaid)
 *  - bill_before: 1 day before the expiry date
 * When an account has devices in several of these stages, the most urgent one is called (today, then overdue, then
 * upcoming). Paying moves the expiry date forward, so the device drops out and the calls stop.
 * One call per account + day + call time (Cache::add), so a second run for the same time does not call again.
 */
class BillCallRemindersCommand extends Command
{
    protected $signature = 'devices:bill_call_reminders {--debug} {--dry-run} {--any-time : run outside the call hour (testing)}
        {--test-device= : TEST: call now for this device id, whatever its expiry date}
        {--stage=today : TEST: before | today | after}
        {--user= : TEST: only this user id (any account, also admin), instead of the device\'s customers}';

    protected $description = 'Due bill reminder calls in the app: 1 day before, on and 3 days after the expiry date';

    const TIMEZONE = 'Asia/Dhaka';

    /** Hours (BD time) of the calls. Keep in step with the schedule in Kernel. */
    const CALL_HOURS = [18, 21];

    /** The second call of the day: only for the bill day and after it, not before. */
    const SECOND_CALL_HOUR = 21;

    /** Days before the expiry date that get calls. */
    const DAYS_BEFORE = 1;

    /** Days after the expiry date that get calls. */
    const DAYS_AFTER = 3;

    public function handle(FcmService $fcm)
    {
        if ($this->option('test-device')) {
            return $this->testCall($fcm);
        }

        $now = Carbon::now(self::TIMEZONE);

        if (!in_array($now->hour, self::CALL_HOURS, true) && !$this->option('any-time')) {
            $this->info("Not a call time ({$now->format('H:i')} BD), nothing sent.");
            return 0;
        }

        $today = $now->copy()->startOfDay();
        // which of the two calls this run is (a manual --any-time run counts as the latest one reached)
        $slot = $now->hour >= self::SECOND_CALL_HOUR ? self::SECOND_CALL_HOUR : self::CALL_HOURS[0];

        $devices = Device::with('users.fcmTokens')
            ->where('active', 1)
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '!=', '0000-00-00')
            ->whereBetween('expiration_date', [
                $this->dbTime($today->copy()->subDays(self::DAYS_AFTER)),
                $this->dbTime($today->copy()->addDays(self::DAYS_BEFORE)->endOfDay()),
            ])
            ->get();

        // Group the due devices by customer: user id => ['user' => User, 'items' => [['device' => Device, 'stage' => array]]]
        $byUser = [];

        foreach ($devices as $device) {
            $expiryDay = $this->expiryDay($device);
            $stage = $expiryDay ? $this->stage((int) $today->diffInDays($expiryDay, false)) : null;
            $tag = "Device #{$device->id} \"{$device->name}\" (exp {$device->expiration_date})";

            if (!$stage) {
                $this->debug("$tag -> SKIP: not in the call days");
                continue;
            }

            if ($slot === self::SECOND_CALL_HOUR && $stage['type'] === 'bill_before') {
                $this->debug("$tag -> SKIP: before the bill day there is only one call a day");
                continue;
            }

            if ($device->isCorporate()) {
                $this->debug("$tag -> SKIP: corporate customer");
                continue;
            }

            // only ACTIVE customer accounts (an inactive / blocked customer is not called), logged in to the app
            $customers = $device->users->filter(function ($user) {
                return CustomerSmsRecipients::isCustomer($user) && $user->active && $user->fcmTokens->isNotEmpty();
            });

            foreach ($customers as $user) {
                $byUser[$user->id]['user'] = $user;
                $byUser[$user->id]['items'][] = ['device' => $device, 'stage' => $stage];
            }
        }

        $sent = 0;

        foreach ($byUser as $userId => $group) {
            $user = $group['user'];
            $type = $this->mostUrgentType($group['items']);
            $dueItems = array_values(array_filter($group['items'], function ($item) use ($type) {
                return $item['stage']['type'] === $type;
            }));
            $key = "bill_call:{$user->id}:{$today->format('Y-m-d')}:{$slot}";

            if ($this->option('dry-run')) {
                $this->debug("User #{$userId} -> WOULD CALL once ({$type}) for " . count($dueItems) . ' device(s)');
                continue;
            }

            // add() is false when this account already got this call: no duplicate calls
            if (!Cache::add($key, 1, now()->addDay())) {
                $this->debug("User #{$userId} -> SKIP: already called at this time today");
                continue;
            }

            try {
                $this->ringCustomer($fcm, $user, array_column($dueItems, 'device'), $dueItems[0]['stage'], $key);
                $sent++;
                $this->debug("User #{$userId} -> CALLED once ({$type}) for " . count($dueItems) . ' device(s)');
            } catch (\Throwable $e) {
                Cache::forget($key);
                Log::error('BillCallReminders: push failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        $this->info("Bill reminder calls sent: {$sent}");

        return 0;
    }

    /**
     * Ring now for one device, to check the call screen and the recorded message on a phone. No time, date or
     * duplicate checks. The phone must be logged in to the app with that user (or a customer of the device).
     */
    private function testCall(FcmService $fcm): int
    {
        $device = Device::with('users.fcmTokens')->find((int) $this->option('test-device'));
        $stage = $this->stage(['before' => 1, 'today' => 0, 'after' => -1][$this->option('stage')] ?? 99);

        if (!$device || !$stage) {
            $this->error('Unknown device id, or --stage is not before / today / after.');
            return 1;
        }

        $users = $device->users->filter(function ($user) {
            return $this->option('user')
                ? (int) $user->id === (int) $this->option('user')
                : CustomerSmsRecipients::isCustomer($user);
        });
        if ($this->option('user') && $users->isEmpty()) {
            $users = \Tobuli\Entities\User::with('fcmTokens')->whereKey((int) $this->option('user'))->get();
        }

        foreach ($users as $user) {
            if ($user->fcmTokens->isEmpty()) {
                $this->line("User #{$user->id} {$user->email}: not logged in to the app on any phone, skipped");
                continue;
            }
            $this->ringCustomer($fcm, $user, [$device], $stage, "bill_call_test:{$device->id}:{$user->id}:" . time());
            $this->info("User #{$user->id} {$user->email}: {$stage['type']} call sent to {$user->fcmTokens->count()} phone(s)");
        }

        return 0;
    }

    /** The stage for the days left until the expiry date, or null when no call is due. */
    private function stage(int $daysLeft): ?array
    {
        if ($daysLeft >= 1 && $daysLeft <= self::DAYS_BEFORE) {
            $due = $daysLeft === 1 ? 'tomorrow' : "in {$daysLeft} days";
            return ['type' => 'bill_before', 'title' => "bill due {$due}", 'message' => "Your bill is due {$due}. Please renew to keep tracking."];
        }
        if ($daysLeft === 0) {
            return ['type' => 'bill_today', 'title' => 'bill due today', 'message' => 'Your bill is due today. Please pay now.'];
        }
        if ($daysLeft < 0 && $daysLeft >= -self::DAYS_AFTER) {
            return ['type' => 'bill_after', 'title' => 'bill overdue', 'message' => 'Your bill is overdue. Please pay immediately.'];
        }

        return null;
    }

    /**
     * Data-only push: the app wakes up and rings for the bill_* type (see FcmService and the app's callAlert.js).
     * Not marked call_alert: app versions before the due bill call (3.0.7) rang every call_alert they did not know
     * as a power cut and played the power cut recording. Those versions now only show it as a notification.
     */
    private function ringCustomer($fcm, $user, array $devices, array $stage, string $key): void
    {
        $count = count($devices);
        $first = $devices[0];
        $name = $count === 1 ? trim((string) $first->name) : "{$count} vehicles";
        $title = trim("{$name} {$stage['title']}");
        $message = $count === 1 ? $stage['message'] : $this->pluralMessage($stage['type'], $count);

        $fcm->send($user, $title, $message, [
            'type' => $stage['type'],
            'bill_call' => '1',
            'data_only' => '1',
            'device_id' => (string) $first->id,
            'device_count' => (string) $count,
            'vehicle_name' => $name,
            'plate_number' => $count === 1 ? trim((string) $first->plate_number) : '',
            'message' => $message,
            'notification_tag' => 'mt-' . str_replace(':', '-', $key),
        ]);
    }

    /** The message of a call that covers several devices. */
    private function pluralMessage(string $type, int $count): string
    {
        if ($type === 'bill_today') {
            return "The bills of {$count} vehicles are due today. Please pay now.";
        }
        if ($type === 'bill_after') {
            return "The bills of {$count} vehicles are overdue. Please pay immediately.";
        }

        return "The bills of {$count} vehicles are due soon. Please renew to keep tracking.";
    }

    /** The stage type to call for when an account has devices in several stages: today, then overdue, then upcoming. */
    private function mostUrgentType(array $items): string
    {
        $types = array_column(array_column($items, 'stage'), 'type');

        foreach (['bill_today', 'bill_after', 'bill_before'] as $type) {
            if (in_array($type, $types, true)) {
                return $type;
            }
        }

        return $types[0];
    }

    /** Expiry calendar day in BD time. */
    private function expiryDay(Device $device): ?Carbon
    {
        try {
            return Carbon::parse($device->expiration_date, config('app.timezone'))->setTimezone(self::TIMEZONE)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** BD time -> database time (app timezone). */
    private function dbTime(Carbon $time): string
    {
        return $time->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    private function debug(string $line): void
    {
        if ($this->option('debug') || $this->option('dry-run')) {
            $this->line($line);
        }
    }
}
