<?php namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Tobuli\Entities\Device;
use Tobuli\Entities\User;
use Tobuli\Helpers\SMS\SMSGatewayManager;
use Carbon\Carbon;

/**
 * Device expiry supervisor (runs every hour).
 *
 * Example: expiry date 30 September
 *  - SMS is sent once a day on 28, 29 and 30 September (2 days before, 1 day before, expiry day)
 *  - MotoTrack: expired devices are NOT deactivated. They stay "Active" with plan status "Expired";
 *    the expiry itself stops tracking (Device::isExpired() hides position, status and sensors)
 *  - once the device has expired, one "expired" SMS is sent
 */
class DeviceExpirySupervisorCommand extends Command
{
    /**
     * --debug   print why each device/user did or did not get an SMS
     * --dry-run do everything except really sending SMS / deactivating
     */
    protected $signature = 'devices:expiry_supervisor {--debug} {--dry-run}';

    protected $description = 'Send expiry SMS on the last 3 days and an expired SMS after expiry (expired devices stay active)';

    /** Bangladesh time */
    const TIMEZONE = 'Asia/Dhaka';

    /** SMS on the expiry day and the 2 days before it */
    const SMS_DAYS_BEFORE = [2, 1, 0];

    /** the device expires at this hour on the expiry day (BD time), same rule as Device::isExpired() */
    const DEACTIVATE_HOUR = Device::EXPIRY_HOUR;

    /** SMS text settings */
    const SMS_RENEW_URL = 'mototrack24.com';
    const SMS_BKASH     = '01818668844';
    const SMS_HELPLINE  = ''; // e.g. '01XXXXXXXXX' - leave empty to hide "Help:"

    public function handle()
    {
        $this->sendExpiryAlerts();
        // MotoTrack: no deactivation on expiry - the device stays active and simply stops tracking
        $this->sendExpiredNotices();

        $this->info("DONE");
    }

    private function sendExpiryAlerts()
    {
        $today = Carbon::now(self::TIMEZONE)->startOfDay();

        // expiry dates (BD calendar days) that get an SMS today: today, tomorrow, the day after
        $from = $today->copy();
        $to   = $today->copy()->addDays(max(self::SMS_DAYS_BEFORE))->endOfDay();

        $devices = Device::with('users')
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '!=', '0000-00-00')
            ->where('active', 1)
            ->whereBetween('expiration_date', [$this->dbTime($from), $this->dbTime($to)])
            ->get();

        $sent = 0;

        $this->debug("Now (BD): " . Carbon::now(self::TIMEZONE) . " | candidates with expiry {$from->toDateString()} .. {$to->toDateString()}: " . $devices->count());

        foreach ($devices as $device) {
            $tag = "Device #{$device->id} \"{$device->name}\" (exp {$device->expiration_date})";

            // MotoTrack: corporate vehicles are handled by hand - no expiry SMS
            if ($device->isCorporate()) { $this->debug("$tag -> SKIP: corporate customer"); continue; }

            // MotoTrack: notifications only to the device's customers - never to admin / manager accounts
            $recipients     = \Tobuli\Helpers\SMS\CustomerSmsRecipients::forDevice($device);
            $pushRecipients = \Tobuli\Helpers\SMS\CustomerSmsRecipients::customersForDevice($device);

            if ($recipients->isEmpty() && $pushRecipients->isEmpty()) { $this->debug("$tag -> SKIP: no customer user"); continue; }

            $expiryDay = $this->expiryDay($device);

            if (!$expiryDay) { $this->debug("$tag -> SKIP: bad expiration_date"); continue; }

            $daysLeft = (int) $today->diffInDays($expiryDay, false);

            if (!in_array($daysLeft, self::SMS_DAYS_BEFORE, true)) { $this->debug("$tag -> SKIP: {$daysLeft} day(s) left"); continue; }

            // expiry day: no SMS/push after 12 PM
            if ($daysLeft === 0 && $this->deactivationTimePassed($expiryDay)) {
                $this->debug("$tag -> SKIP: expiry day after 12 PM"); continue;
            }

            $body = \Tobuli\Helpers\SMS\CustomerSmsText::clean($this->expiryMessage($device, $expiryDay, $daysLeft));
            $pushTitle = $daysLeft === 0 ? 'Device Expires Today' : 'Device Expiring Soon';

            // MotoTrack: send FCM push notification to all customer accounts of this device (once per day)
            foreach ($pushRecipients as $user) {
                $pushKey = "device_expiry_push:{$device->id}:{$user->id}:" . $today->format('Y-m-d');
                if (Cache::has($pushKey)) {
                    continue;
                }
                if ($this->option('dry-run')) {
                    $this->debug("$tag user #{$user->id} -> WOULD PUSH ({$pushTitle}): {$body}");
                    continue;
                }
                try {
                    if (Cache::add($pushKey, 1, now()->addDays(2))) {
                        app(\Tobuli\Services\FcmService::class)->send($user, $pushTitle, $body, [
                            'type'      => 'expiring_device',
                            'device_id' => (string) $device->id,
                        ]);
                    }
                } catch (\Throwable $e) {
                    \Log::warning('DeviceExpirySupervisor: expiry push failed', [
                        'device_id' => $device->id,
                        'user_id'   => $user->id,
                        'error'     => $e->getMessage(),
                    ]);
                }
            }

            foreach ($recipients as $user) {
                $utag = "$tag user #{$user->id} {$user->email}";

                if (empty($user->phone_number)) { $this->debug("$utag -> SKIP: user has no phone number"); continue; }

                // once per device + user + day (the command runs every hour)
                $cacheKey = "device_expiry_sms:{$device->id}:{$user->id}:" . $today->format('Y-m-d');

                if (Cache::has($cacheKey)) { $this->debug("$utag -> SKIP: already sent today"); continue; }

                if ($this->option('dry-run')) {
                    $this->debug("$utag -> WOULD SEND to {$user->phone_number} via " . $this->gatewayLabel($user));
                    $this->debug("   SMS (" . mb_strlen($body) . " chars): {$body}");
                    continue;
                }

                try {
                    $this->sendExpirySms($user, $user->phone_number, $body);
                    Cache::put($cacheKey, 1, now()->addDays(2));
                    $sent++;
                    $this->debug("$utag -> SENT to {$user->phone_number} via " . $this->gatewayLabel($user));
                } catch (\Throwable $e) {
                    $this->debug("$utag -> FAILED: " . $e->getMessage());
                    \Log::error('DeviceExpirySupervisor: SMS failed', [
                        'device_id' => $device->id,
                        'user_id'   => $user->id,
                        'error'     => $e->getMessage(),
                    ]);
                }
            }
        }

        $this->info("Expiry alerts sent: {$sent}");
    }

    /**
     * One "expired" SMS per device + expiry date, after the device has expired or been deactivated
     * (by this command at 12 PM or by the standard GPSWox expiration check). Looks back 3 days so a
     * missed run still sends it.
     */
    private function sendExpiredNotices()
    {
        $now = Carbon::now(self::TIMEZONE);

        // 3 days back so a missed run still sends it, plus the extra (grace) time after the expiry
        $lookBack = $now->copy()->subDays(3)->subSeconds(Device::extraExpirationTime())->startOfDay();

        $devices = Device::with('users')
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '!=', '0000-00-00')
            ->where('expiration_date', '>=', $this->dbTime($lookBack))
            ->where('expiration_date', '<=', $this->dbTime($now->copy()->endOfDay()))
            ->get();

        $sent = 0;

        foreach ($devices as $device) {
            $expiryDay = $this->expiryDay($device);
            if (!$expiryDay) continue;

            $tag = "Device #{$device->id} \"{$device->name}\" (exp {$device->expiration_date})";

            if ($device->isCorporate()) { $this->debug("$tag -> expired SMS SKIP: corporate customer"); continue; }

            // MotoTrack: only the expiry date counts - deactivating a device must never send an SMS.
            // Expired = 12 PM (BD) on the expiry day passed (plus the extra time), when tracking really stops.
            $isExpired = $device->isExpired();

            if (!$isExpired) { $this->debug("$tag -> expired SMS: not expired yet"); continue; }

            // MotoTrack: notifications only to the device's customers - never to admin / manager accounts
            $recipients     = \Tobuli\Helpers\SMS\CustomerSmsRecipients::forDevice($device);
            $pushRecipients = \Tobuli\Helpers\SMS\CustomerSmsRecipients::customersForDevice($device);

            if ($recipients->isEmpty() && $pushRecipients->isEmpty()) { $this->debug("$tag -> expired notice SKIP: no customer user"); continue; }

            $body = \Tobuli\Helpers\SMS\CustomerSmsText::clean($this->expiredMessage($device, $expiryDay));

            // MotoTrack: send FCM push notification when device expires (once per expiry date)
            foreach ($pushRecipients as $user) {
                $pushKey = "device_expired_push:{$device->id}:{$user->id}:" . $expiryDay->format('Y-m-d');
                if (Cache::has($pushKey)) {
                    continue;
                }
                if ($this->option('dry-run')) {
                    $this->debug("$tag user #{$user->id} -> WOULD PUSH expired: {$body}");
                    continue;
                }
                try {
                    if (Cache::add($pushKey, 1, now()->addDays(10))) {
                        app(\Tobuli\Services\FcmService::class)->send($user, 'Device Expired', $body, [
                            'type'      => 'expired_device',
                            'device_id' => (string) $device->id,
                        ]);
                    }
                } catch (\Throwable $e) {
                    \Log::warning('DeviceExpirySupervisor: expired push failed', [
                        'device_id' => $device->id,
                        'user_id'   => $user->id,
                        'error'     => $e->getMessage(),
                    ]);
                }
            }

            foreach ($recipients as $user) {
                $utag = "$tag user #{$user->id} {$user->email}";

                if (empty($user->phone_number)) { $this->debug("$utag -> expired SMS SKIP: user has no phone number"); continue; }

                $cacheKey = "device_expired_sms:{$device->id}:{$user->id}:" . $expiryDay->format('Y-m-d');
                if (Cache::has($cacheKey)) { $this->debug("$utag -> expired SMS SKIP: already sent"); continue; }

                if ($this->option('dry-run')) {
                    $this->debug("$utag -> WOULD SEND expired SMS to {$user->phone_number}: {$body}");
                    continue;
                }

                try {
                    $this->sendExpirySms($user, $user->phone_number, $body);
                    Cache::put($cacheKey, 1, now()->addDays(10));
                    $sent++;
                    $this->debug("$utag -> expired SMS SENT to {$user->phone_number}");
                } catch (\Throwable $e) {
                    $this->debug("$utag -> expired SMS FAILED: " . $e->getMessage());
                    \Log::error('DeviceExpirySupervisor: expired SMS failed', [
                        'device_id' => $device->id, 'user_id' => $user->id, 'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $this->info("Expired SMS sent: {$sent}");
    }

    private function expiredMessage(Device $device, Carbon $expiryDay): string
    {
        $vehicle = trim((string) $device->name);
        $plate   = trim((string) $device->plate_number);

        if ($plate !== '' && strcasecmp($plate, $vehicle) !== 0) {
            $vehicle .= " ({$plate})";
        }

        return "Your vehicle {$vehicle} expired on " . $expiryDay->format('d M Y')
            . ' and tracking is stopped'
            . ". " . $this->renewText($device);
    }

    /**
     * Send through the user's own SMS gateway when they have one, otherwise through the
     * system (admin) SMS gateway.
     *
     * The old code called the global sendSMS() helper, which silently returns without sending
     * when the user lacks the "SMS gateway" permission (normal customers) and never uses the
     * system gateway - so customers never received the expiry SMS. Throws on any failure.
     */
    private function sendExpirySms(User $user, string $phone, string $body): void
    {
        $manager = new SMSGatewayManager();

        if ($user->canSendSMS()) {
            $manager->loadSender($user)->send($phone, $body);
            return;
        }

        $system = settings('sms_gateway');

        if (empty($system) || empty($system['enabled'])) {
            throw new \RuntimeException('System SMS gateway is not enabled (Admin > SMS gateway)');
        }

        $manager->loadSender($user, $system)->send($phone, $body);
    }

    /**
     * Short customer SMS.
     */
    private function expiryMessage(Device $device, Carbon $expiryDay, int $daysLeft): string
    {
        $vehicle = trim((string) $device->name);
        $plate   = trim((string) $device->plate_number);

        if ($plate !== '' && strcasecmp($plate, $vehicle) !== 0) {
            $vehicle .= " ({$plate})";
        }

        $date = $expiryDay->format('d M Y');

        if ($daysLeft >= 2) {
            $left = "{$daysLeft} days left";
        } elseif ($daysLeft === 1) {
            $left = "1 day left";
        } else {
            $left = "today";
        }

        return "Your vehicle {$vehicle} expires on {$date} ({$left}). " . $this->renewText($device);
    }

    /**
     * "Pay Tk 500: https://mototrack24.com/p/1d-3fa9c2e1" (per-device DGePay link).
     * Falls back to the bKash number when the device has no plan / no customer.
     */
    private function renewText(Device $device): string
    {
        try {
            $links = app(\Tobuli\Services\PaymentLinkService::class);
            $plan  = $links->planFor($device);

            if ($plan && $links->payer($device)) {
                $amount = rtrim(rtrim(number_format((float) $plan->price, 2, '.', ''), '0'), '.');

                return "Pay Tk {$amount}: " . $links->url($device);
            }
        } catch (\Throwable $e) {
            \Log::warning('ExpirySupervisor: payment link failed', ['device_id' => $device->id, 'error' => $e->getMessage()]);
        }

        return "Renew now bKash: " . self::SMS_BKASH;
    }

    private function gatewayLabel(User $user): string
    {
        return $user->canSendSMS() ? 'user gateway' : 'system gateway';
    }

    private function debug(string $line): void
    {
        if ($this->option('debug') || $this->option('dry-run')) {
            $this->line($line);
        }
    }

    /**
     * Expiry calendar day in BD time.
     */
    private function expiryDay(Device $device): ?Carbon
    {
        if (empty($device->expiration_date)) return null;

        try {
            return Carbon::parse($device->expiration_date, config('app.timezone'))
                ->setTimezone(self::TIMEZONE)
                ->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * true from 12:00 PM (BD) on the expiry day onwards
     */
    private function deactivationTimePassed(Carbon $expiryDay): bool
    {
        $deactivateAt = $expiryDay->copy()->setTime(self::DEACTIVATE_HOUR, 0, 0);

        return Carbon::now(self::TIMEZONE)->greaterThanOrEqualTo($deactivateAt);
    }

    /**
     * BD time -> database time (app timezone)
     */
    private function dbTime(Carbon $time): string
    {
        return $time->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }
}
