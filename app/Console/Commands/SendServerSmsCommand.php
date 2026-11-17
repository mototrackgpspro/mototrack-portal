<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;
use Tobuli\Entities\User;
use Tobuli\Helpers\SMS\SMSGatewayManager;
use Tobuli\Services\DeviceActivationLog;
use Tobuli\Services\DeviceConfigService;
use Tobuli\Services\PermissionService;

/**
 * Send the "point to this server" SMS to devices that are OFFLINE / not connected, so their trackers come back to
 * gps.mototrack24.com. The SMS is queued (queue "send"), and every device gets a row in the Device activation report.
 *
 *   php artisan devices:server-sms                 # dry run: only shows how many devices would get the SMS
 *   php artisan devices:server-sms --send          # actually queue the SMS (up to --limit devices)
 *   php artisan devices:server-sms --send --limit=300
 *   php artisan devices:server-sms --send --command="SERVER,1,gps.mototrack24.com,6023,0#"
 *
 * Safe to repeat: a device that already got this SMS in the last --cooldown hours is skipped, so running it again
 * only reaches the devices that still have not come back.
 */
class SendServerSmsCommand extends Command
{
    protected $signature = 'devices:server-sms
        {--send : actually queue the SMS (without this flag nothing is sent, only counted)}
        {--limit=200 : the most devices to send to in one run}
        {--cooldown=24 : do not send again to a device that already got this SMS in the last N hours}
        {--command= : the SMS text (default: the SERVER command, or env DEVICE_SERVER_SMS_COMMAND)}';

    protected $description = 'Send the server-pointing SMS to offline / not-connected devices (queued, logged in the activation report)';

    const SOURCE = 'Server SMS';

    public function handle(DeviceConfigService $configService): int
    {
        $send     = (bool) $this->option('send');
        $limit    = max(1, (int) $this->option('limit'));
        $cooldown = max(0, (int) $this->option('cooldown'));
        $command  = trim((string) ($this->option('command')
            ?: env('DEVICE_SERVER_SMS_COMMAND', 'SERVER,1,gps.mototrack24.com,6023,0#')));

        if ($command === '') {
            $this->error('No SMS command to send.');
            return self::FAILURE;
        }

        $admin = User::where('group_id', PermissionService::GROUP_ADMIN)->where('active', 1)->orderBy('id')->first();
        if (! $admin) {
            $this->error('No active admin user to send as.');
            return self::FAILURE;
        }

        // the sender is prepared once; only needed when actually sending
        $sender = null;
        if ($send) {
            try {
                $sender = $this->sender($admin);
                $configService->setSmsManager($sender);
            } catch (\Throwable $e) {
                $this->error('SMS gateway is not set up (Setup -> SMS gateway): ' . $e->getMessage());
                return self::FAILURE;
            }
        }

        // devices that got this SMS within the cooldown window: skipped (one query, not one per device)
        $recent = [];
        if ($cooldown > 0 && DeviceActivationLog::ensureTable()) {
            $recent = DB::table(DeviceActivationLog::TABLE)
                ->where('source', self::SOURCE)
                ->where('created_at', '>=', date('Y-m-d H:i:s', time() - $cooldown * 3600))
                ->whereNotNull('imei')
                ->pluck('imei')
                ->flip()
                ->all();
        }

        $timeoutSeconds = (int) settings('main_settings.default_object_online_timeout') * 60;
        $offlineBefore  = time() - $timeoutSeconds;

        $offline = 0;   // offline devices with a SIM (would-be targets)
        $queued  = 0;   // SMS actually queued this run
        $skipped = 0;   // offline+SIM but in cooldown

        Device::query()
            ->where('active', 1)
            ->whereNotNull('sim_number')
            ->where('sim_number', '!=', '')
            ->with('traccar')
            ->orderBy('id')
            ->chunkById(300, function ($devices) use (
                &$offline, &$queued, &$skipped, $recent, $offlineBefore, $send, $limit, $command, $admin, $configService
            ) {
                foreach ($devices as $device) {
                    // offline = never reported, or last server contact older than the online timeout (same as the dashboard)
                    $serverTime = strtotime((string) $device->getServerTime());
                    if ($serverTime >= $offlineBefore) {
                        continue; // online: leave it alone
                    }

                    $offline++;

                    if (isset($recent[$device->imei])) {
                        $skipped++;
                        continue;
                    }

                    if (! $send) {
                        continue; // dry run: only count
                    }

                    if ($queued >= $limit) {
                        return false; // enough for this run; the rest follow next time
                    }

                    try {
                        $configService->configureDevice($device->sim_number, [], [$command], [
                            'device'   => $device,
                            'user'     => $admin,
                            'source'   => self::SOURCE,
                            'send_now' => false, // queue worker sends them one by one
                        ]);
                        $queued++;
                    } catch (\Throwable $e) {
                        \Log::error('devices:server-sms ' . $device->imei . ': ' . $e->getMessage());
                        $this->warn("  {$device->imei}: {$e->getMessage()}");
                    }
                }

                return true;
            });

        $this->info("Offline devices with a SIM: {$offline}. Already sent in the last {$cooldown}h (skipped): {$skipped}.");

        if (! $send) {
            $eligible = max(0, $offline - $skipped);
            $this->line("Dry run — nothing was sent. {$eligible} device(s) would get the SMS (up to --limit={$limit} per run).");
            $this->line('Add --send to queue them. Command: ' . $command);
        } else {
            $this->info("Queued the SMS for {$queued} device(s). They appear in My report -> Device activation report.");
            if ($queued >= $limit) {
                $this->line("Stopped at --limit={$limit}. Run again to reach the rest.");
            }
        }

        return self::SUCCESS;
    }

    private function sender(User $admin)
    {
        if (settings('sms_gateway.use_as_system_gateway')) {
            $args = ['request_method' => 'system'];
        } elseif ($admin->sms_gateway) {
            $args = null;
        } else {
            $args = ['request_method' => 'server'];
        }

        return (new SMSGatewayManager())->loadSender($admin, $args);
    }
}
