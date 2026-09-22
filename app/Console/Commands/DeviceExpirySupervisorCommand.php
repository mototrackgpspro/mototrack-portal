<?php namespace App\Console\Commands;

use Illuminate\Console\Command;
use Tobuli\Entities\Device;
use Carbon\Carbon;

class DeviceExpirySupervisorCommand extends Command
{
    protected $name = 'devices:expiry_supervisor';

    protected $description = 'Auto-deactivate expired devices and send SMS alerts 3 days before expiry';

    public function handle()
    {
        $this->sendExpiryAlerts();
        $this->deactivateExpired();

        $this->info("DONE");
    }

    private function sendExpiryAlerts()
    {
        $now = Carbon::now(config('app.timezone'));
        $targetDate = $now->copy()->addDays(3)->startOfDay();
        $targetDateEnd = $now->copy()->addDays(3)->endOfDay();

        $devices = Device::with('users')
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '!=', '0000-00-00')
            ->where('active', 1)
            ->whereBetween('expiration_date', [$targetDate, $targetDateEnd])
            ->get();

        $sent = 0;

        foreach ($devices as $device) {
            if ($device->users->isEmpty()) continue;

            foreach ($device->users as $user) {
                if (empty($user->phone_number)) continue;

                if (!$user->canSendSMS()) {
                    $smsConfig = settings('sms_gateway');
                    if (!$smsConfig || !$smsConfig['enabled'] || !$smsConfig['use_as_system_gateway']) {
                        continue;
                    }
                }

                $expiryDate = Carbon::parse($device->expiration_date)->format('Y-m-d');

                $body = "Dear {$user->email},\n"
                    . "Your device \"{$device->name}\" ({$device->plate_number}) subscription will expire on {$expiryDate}.\n"
                    . "Please renew to avoid service interruption.";

                try {
                    sendSMS($user->phone_number, $body, $user);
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
        $now = Carbon::now(config('app.timezone'))->format('Y-m-d H:i:s');

        $devices = Device::where('active', 1)
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '!=', '0000-00-00')
            ->where('expiration_date', '<', $now)
            ->get();

        $deactivated = 0;

        foreach ($devices as $device) {
            $device->update(['active' => false]);
            $deactivated++;
        }

        $this->info("Devices deactivated: {$deactivated}");
    }
}
