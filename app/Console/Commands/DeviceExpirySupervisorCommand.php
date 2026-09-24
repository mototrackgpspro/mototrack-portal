<?php namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Tobuli\Entities\Device;
use Carbon\Carbon;

/**
 * Device expiry supervisor (runs every hour).
 *
 * Example: expiry date 30 September
 *  - SMS is sent once a day on 28, 29 and 30 September (2 days before, 1 day before, expiry day)
 *  - the device is deactivated on 30 September at 12:00 PM Bangladesh time
 *  - devices of CORPORATE users are never deactivated automatically (they still get the SMS)
 */
class DeviceExpirySupervisorCommand extends Command
{
    protected $name = 'devices:expiry_supervisor';

    protected $description = 'Send expiry SMS on the last 3 days and deactivate expired individual devices at 12 PM BD time';

    /** Bangladesh time */
    const TIMEZONE = 'Asia/Dhaka';

    /** SMS on the expiry day and the 2 days before it */
    const SMS_DAYS_BEFORE = [2, 1, 0];

    /** deactivation time on the expiry day (BD time) */
    const DEACTIVATE_HOUR = 12;

    public function handle()
    {
        $this->sendExpiryAlerts();
        $this->deactivateExpired();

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

        foreach ($devices as $device) {
            if ($device->users->isEmpty()) continue;

            $expiryDay = $this->expiryDay($device);

            if (!$expiryDay) continue;

            $daysLeft = (int) $today->diffInDays($expiryDay, false);

            if (!in_array($daysLeft, self::SMS_DAYS_BEFORE, true)) continue;

            // expiry day: individual devices are switched off at 12 PM, no SMS after that
            if ($daysLeft === 0 && $this->deactivationTimePassed($expiryDay) && !$this->isCorporate($device)) continue;

            foreach ($device->users as $user) {
                if (empty($user->phone_number)) continue;

                if (!$user->canSendSMS()) {
                    $smsConfig = settings('sms_gateway');
                    if (!$smsConfig || !$smsConfig['enabled'] || !$smsConfig['use_as_system_gateway']) {
                        continue;
                    }
                }

                // once per device + user + day (the command runs every hour)
                $cacheKey = "device_expiry_sms:{$device->id}:{$user->id}:" . $today->format('Y-m-d');

                if (Cache::has($cacheKey)) continue;

                $expiryDate = $expiryDay->format('Y-m-d');

                $body = "Dear {$user->email},\n"
                    . "Your device \"{$device->name}\" ({$device->plate_number}) subscription will expire on {$expiryDate}.\n"
                    . "Please renew to avoid service interruption.";

                try {
                    sendSMS($user->phone_number, $body, $user);
                    Cache::put($cacheKey, 1, now()->addDays(2));
                    $sent++;
                } catch (\Exception $e) {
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

    private function deactivateExpired()
    {
        $now = Carbon::now(self::TIMEZONE);

        // candidates: expiry day is today or earlier (checked per device below)
        $devices = Device::with('users')
            ->where('active', 1)
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '!=', '0000-00-00')
            ->where('expiration_date', '<=', $this->dbTime($now->copy()->endOfDay()))
            ->get();

        $deactivated = 0;
        $skippedCorporate = 0;

        foreach ($devices as $device) {
            $expiryDay = $this->expiryDay($device);

            if (!$expiryDay || !$this->deactivationTimePassed($expiryDay)) continue;

            // corporate customers' devices are never deactivated automatically
            if ($this->isCorporate($device)) {
                $skippedCorporate++;
                continue;
            }

            $device->update(['active' => false]);
            $deactivated++;
        }

        $this->info("Devices deactivated: {$deactivated}, corporate skipped: {$skippedCorporate}");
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
     * Device belongs to a corporate customer (any of its users has user type "corporate").
     */
    private function isCorporate(Device $device): bool
    {
        return $device->users->contains(function ($user) {
            return ($user->user_type ?? null) === 'corporate';
        });
    }

    /**
     * BD time -> database time (app timezone)
     */
    private function dbTime(Carbon $time): string
    {
        return $time->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }
}
