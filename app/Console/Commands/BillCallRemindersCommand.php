<?php namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tobuli\Entities\Device;
use Tobuli\Helpers\SMS\CustomerSmsRecipients;
use Tobuli\Services\FcmService;

/**
 * Due bill reminder calls in the MotoTrack app (runs at 3, 6 and 9 PM Bangladesh time, see Kernel).
 *
 * The app rings like an incoming call (same screen as the power cut call alert) with the device name, and plays one
 * of three recorded messages:
 *  - bill_before: 1, 2 and 3 days before the expiry date
 *  - bill_today:  on the expiry date
 *  - bill_after:  1, 2 and 3 days after the expiry date (still unpaid)
 * Paying moves the expiry date forward, so the device drops out of these days and the calls stop at the next slot.
 * One call per device + customer + day + slot (Cache::add), so a second run in the same slot does not call again.
 */
class BillCallRemindersCommand extends Command
{
    protected $signature = 'devices:bill_call_reminders {--debug} {--dry-run} {--any-time : run outside 3/6/9 PM (testing)}
        {--test-device= : TEST: call now for this device id, whatever its expiry date}
        {--stage=today : TEST: before | today | after}
        {--user= : TEST: only this user id (any account, also admin), instead of the device\'s customers}';

    protected $description = 'Due bill reminder calls in the app: 3 days before, on and 3 days after the expiry date';

    const TIMEZONE = 'Asia/Dhaka';

    /** Hours (BD time) of the calls. Keep in step with the schedule in Kernel. */
    const CALL_HOURS = [15, 18, 21];

    /** Days before / after the expiry date that get calls. */
    const DAYS_AROUND = 3;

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

        $devices = Device::with('users.fcmTokens')
            ->where('active', 1)
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '!=', '0000-00-00')
            ->whereBetween('expiration_date', [
                $this->dbTime($today->copy()->subDays(self::DAYS_AROUND)),
                $this->dbTime($today->copy()->addDays(self::DAYS_AROUND)->endOfDay()),
            ])
            ->get();

        $sent = 0;

        foreach ($devices as $device) {
            $expiryDay = $this->expiryDay($device);
            $stage = $expiryDay ? $this->stage((int) $today->diffInDays($expiryDay, false)) : null;
            $tag = "Device #{$device->id} \"{$device->name}\" (exp {$device->expiration_date})";

            if (!$stage) {
                $this->debug("$tag -> SKIP: not in the call days");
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
                $key = "bill_call:{$device->id}:{$user->id}:{$today->format('Y-m-d')}:{$now->hour}";

                if ($this->option('dry-run')) {
                    $this->debug("$tag user #{$user->id} -> WOULD CALL ({$stage['type']})");
                    continue;
                }

                // add() is false when this slot was already called: no duplicate calls
                if (!Cache::add($key, 1, now()->addDay())) {
                    $this->debug("$tag user #{$user->id} -> SKIP: already called in this slot");
                    continue;
                }

                try {
                    $this->ringCustomer($fcm, $user, $device, $stage, $key);
                    $sent++;
                    $this->debug("$tag user #{$user->id} -> CALLED ({$stage['type']})");
                } catch (\Throwable $e) {
                    Log::error('BillCallReminders: push failed', ['device_id' => $device->id, 'user_id' => $user->id, 'error' => $e->getMessage()]);
                }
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
        $stage = $this->stage(['before' => 3, 'today' => 0, 'after' => -1][$this->option('stage')] ?? 99);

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
            $this->ringCustomer($fcm, $user, $device, $stage, "bill_call_test:{$device->id}:{$user->id}:" . time());
            $this->info("User #{$user->id} {$user->email}: {$stage['type']} call sent to {$user->fcmTokens->count()} phone(s)");
        }

        return 0;
    }

    /** The stage for the days left until the expiry date, or null when no call is due. */
    private function stage(int $daysLeft): ?array
    {
        if ($daysLeft >= 1 && $daysLeft <= self::DAYS_AROUND) {
            $due = $daysLeft === 1 ? 'tomorrow' : "in {$daysLeft} days";
            return ['type' => 'bill_before', 'title' => "bill due {$due}", 'message' => "Your bill is due {$due}. Please renew to keep tracking."];
        }
        if ($daysLeft === 0) {
            return ['type' => 'bill_today', 'title' => 'bill due today', 'message' => 'Your bill is due today. Please pay now.'];
        }
        if ($daysLeft < 0 && $daysLeft >= -self::DAYS_AROUND) {
            return ['type' => 'bill_after', 'title' => 'bill overdue', 'message' => 'Your bill is overdue. Please pay immediately.'];
        }

        return null;
    }

    /**
     * Data-only push: the app wakes up and rings for the bill_* type (see FcmService and the app's callAlert.js).
     * Not marked call_alert: app versions before the due bill call (3.0.7) rang every call_alert they did not know
     * as a power cut and played the power cut recording. Those versions now only show it as a notification.
     */
    private function ringCustomer(FcmService $fcm, $user, Device $device, array $stage, string $key): void
    {
        $name = trim((string) $device->name);
        $title = trim("{$name} {$stage['title']}");

        $fcm->send($user, $title, $stage['message'], [
            'type' => $stage['type'],
            'bill_call' => '1',
            'data_only' => '1',
            'device_id' => (string) $device->id,
            'vehicle_name' => $name,
            'plate_number' => trim((string) $device->plate_number),
            'message' => $stage['message'],
            'notification_tag' => 'mt-' . str_replace(':', '-', $key),
        ]);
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
