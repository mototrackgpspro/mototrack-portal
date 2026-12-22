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
 * Send the "point to this server" SMS (SERVER,1,gps.mototrack24.com,6023,0#) followed by RESET# to devices that are
 * OFFLINE / not connected, so their trackers come back to gps.mototrack24.com. Expired and inactive devices are skipped.
 * The SMS is queued (queue "send"), and every device gets a row in the Device activation report.
 *
 *   php artisan devices:server-sms                 # dry run: only shows how many devices would get the SMS
 *   php artisan devices:server-sms --send          # actually queue the SMS (up to --limit devices)
 *   php artisan devices:server-sms --send --limit=300
 *   php artisan devices:server-sms --send --command="SERVER,1,gps.mototrack24.com,6023,0#"
 *
 *   php artisan devices:server-sms --user=01714651012 --command="SERVER,1,bgd-gpsdev.tracksolidpro.com,21100,0#" --send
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
        {--command=* : SMS text, repeat for several, sent in order (default: the SERVER command, then RESET#)}
        {--user= : only this customer (username / phone, last 10 digits): ALL their active, non-expired devices, online or not, no cooldown}
        {--exclude= : extra customer phone numbers whose devices to skip, comma separated}';

    protected $description = 'Send the server-pointing SMS to offline / not-connected devices (queued, logged in the activation report)';

    const SOURCE = 'Server SMS';

    /** Customers whose devices must never get the server SMS (add more with --exclude or env DEVICE_SERVER_SMS_EXCLUDE_PHONES). */
    const DEFAULT_EXCLUDE_PHONES = [
        '01713039197', // Tamiz Uddin
        '01305577543', // Rakib Motors / Monju Sarker
    ];

    public function handle(DeviceConfigService $configService): int
    {
        $send     = (bool) $this->option('send');
        $limit    = max(1, (int) $this->option('limit'));
        $cooldown = max(0, (int) $this->option('cooldown'));
        $userOpt  = trim((string) $this->option('user'));
        $targetIds = null; // device ids of the chosen customer
        if ($userOpt !== '') {
            $targetIds = $this->customerDeviceIds($userOpt);
            if ($targetIds === null) {
                $this->error("No customer found for '{$userOpt}'.");
                return self::FAILURE;
            }
            $cooldown = 0; // explicit one-customer run: always send
            $this->line('Customer ' . $userOpt . ': ' . count($targetIds) . ' device(s) linked.');
        }
        // two SMS per device, sent in this order by one queued job: point to the server, then reboot the tracker
        $commands = array_values(array_filter(array_map('trim', (array) $this->option('command'))));
        if (! $commands) {
            $commands = [
                trim((string) env('DEVICE_SERVER_SMS_COMMAND', 'SERVER,1,gps.mototrack24.com,6023,0#')),
                trim((string) env('DEVICE_RESET_SMS_COMMAND', 'RESET#')),
            ];
            $commands = array_values(array_filter($commands));
        }

        if (! $commands) {
            $this->error('No SMS command to send.');
            return self::FAILURE;
        }
        $command = implode(' | ', $commands); // for the messages below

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

        // devices of excluded customers: never sent to (matched by main number / phone, last 10 digits)
        $excludedDeviceIds = $this->excludedDeviceIds();

        $timeoutSeconds = (int) settings('main_settings.default_object_online_timeout') * 60;
        $offlineBefore  = time() - $timeoutSeconds;

        $offline  = 0;   // offline devices with a SIM (would-be targets)
        $queued   = 0;   // SMS actually queued this run
        $skipped  = 0;   // offline+SIM but in cooldown
        $excluded = 0;   // devices of excluded customers

        Device::query()
            ->where('active', 1)
            ->whereNotNull('sim_number')
            ->where('sim_number', '!=', '')
            ->with('traccar')
            ->orderBy('id')
            ->chunkById(300, function ($devices) use (
                &$offline, &$queued, &$skipped, &$excluded, $recent, $excludedDeviceIds, $offlineBefore, $send, $limit, $commands, $admin, $configService, $targetIds
            ) {
                foreach ($devices as $device) {
                    if ($targetIds !== null && ! isset($targetIds[$device->id])) {
                        continue;
                    }

                    // excluded customer: never send, whatever the device state
                    if (isset($excludedDeviceIds[$device->id])) {
                        $excluded++;
                        continue;
                    }

                    // expired devices are never sent to (same isExpired() rule as the Offline list / dashboard)
                    if ($device->isExpired()) {
                        continue;
                    }

                    // offline = never reported, or last server contact older than the online timeout (same as the dashboard)
                    $serverTime = strtotime((string) $device->getServerTime());
                    if ($targetIds === null && $serverTime >= $offlineBefore) {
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
                        $configService->configureDevice($device->sim_number, [], $commands, [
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

        $this->info("Offline devices with a SIM: {$offline}. Already sent in the last {$cooldown}h (skipped): {$skipped}. Excluded customers' devices skipped: {$excluded}.");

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

    /** device ids that belong to the excluded customers (keys of the returned array) */
    private function excludedDeviceIds(): array
    {
        $raw = array_merge(self::DEFAULT_EXCLUDE_PHONES, explode(',', (string) ($this->option('exclude')
            ?: env('DEVICE_SERVER_SMS_EXCLUDE_PHONES', ''))));

        $last10 = [];
        foreach ($raw as $p) {
            $digits = preg_replace('/\D+/', '', (string) $p);
            if (strlen($digits) >= 10) {
                $last10[substr($digits, -10)] = true;
            }
        }
        $last10 = array_keys($last10);

        if (! $last10) {
            return [];
        }

        $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";

        $userIds = User::where(function ($q) use ($last10, $clean) {
            $q->whereIn(DB::raw("RIGHT($clean, 10)"), $last10)
                ->orWhereIn(DB::raw('RIGHT(username, 10)'), $last10);
        })->pluck('id')->all();

        if (! $userIds) {
            return [];
        }

        return DB::table('user_device_pivot')
            ->whereIn('user_id', $userIds)
            ->pluck('device_id')
            ->flip()
            ->all();
    }

    /** device ids (as keys) of one customer matched by phone / username, last 10 digits; null if no such user */
    private function customerDeviceIds(string $phone): ?array
    {
        $digits = substr(preg_replace('/\D+/', '', $phone), -10);
        if (strlen($digits) < 10) {
            return null;
        }
        $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";

        $userIds = User::where(function ($q) use ($digits, $clean) {
            $q->where(DB::raw("RIGHT($clean, 10)"), $digits)
                ->orWhere(DB::raw('RIGHT(username, 10)'), $digits);
        })->pluck('id')->all();

        if (! $userIds) {
            return null;
        }

        return DB::table('user_device_pivot')->whereIn('user_id', $userIds)->pluck('device_id')->flip()->all();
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
