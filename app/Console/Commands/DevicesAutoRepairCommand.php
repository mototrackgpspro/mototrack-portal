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
 * MotoTrack: repairs trackers that are connected (the portal shows them online) but have not sent a new GPS
 * location for a long time. Such a tracker gets, by SMS through the "send" queue:
 *   APN,<apn of its SIM operator>#   (Banglalink / Grameenphone / Robi-Airtel, from the SIM number)
 *   SERVER,1,gps.mototrack24.com,6023,0#   (the same command as "Point to MotoTrack server")
 *   RESET#
 *
 * SMS only to a device that is active (not expired) AND has an active customer (a non-admin user who is active and
 * not deleted). Stock trackers that belong only to an admin, and devices of inactive / deleted customers, get nothing.
 * Both are checked again just before each send. Only GT06 trackers with the ignition ON are repaired: "Update settings" turns the GPS off 30 minutes after the
 * vehicle stops (SENDS,30#), so a parked vehicle with no new location is normal and must not be restarted.
 * The ignition alone is not enough (many trackers report the ignition ON while parked: ACC wire on permanent power or
 * not connected), so a tracker that had already been standing still for --sleep-minutes at its last GPS location is
 * treated as "GPS sleeping" and skipped. Only a GPS that stopped while the vehicle was moving (or had just stopped) is repaired.
 * A tracker is repaired at most once per --cooldown hours, and at most --limit trackers per run (SMS cost).
 * Every send is shown in the Device Activation report (source "Auto repair").
 *
 *   php artisan devices:auto_repair --dry-run     list what would be sent, send nothing
 */
class DevicesAutoRepairCommand extends Command
{
    const SOURCE = 'Auto repair';

    protected $signature = 'devices:auto_repair
        {--minutes=30 : no new GPS location for this many minutes}
        {--cooldown=6 : hours before the same tracker is repaired again}
        {--limit=30 : most trackers repaired in one run}
        {--include-ignition-off : also repair trackers whose ignition is off or unknown}
        {--sleep-minutes=20 : standing still this long at the last GPS location = GPS sleep (SENDS,30#), not a fault}
        {--dry-run : only list the trackers, send nothing}';

    protected $description = 'SMS APN + server + restart to connected trackers that send no new GPS location';

    /** SIM prefix (after the leading 0) => APN */
    const OPERATOR_APN = [
        '19' => 'blweb',       // Banglalink
        '14' => 'blweb',       // Banglalink
        '17' => 'gpinternet',  // Grameenphone
        '13' => 'gpinternet',  // Grameenphone
        '18' => 'internet',    // Robi
        '16' => 'internet',    // Airtel (Robi)
    ];

    public function handle()
    {
        $minutes  = max(10, (int) $this->option('minutes'));
        $cooldown = max(1, (int) $this->option('cooldown'));
        $limit    = max(1, (int) $this->option('limit'));
        $dryRun   = (bool) $this->option('dry-run');

        // MotoTrack: AUTO_REPAIR_ENABLED=false in .env = this server never sends repair SMS (e.g. Server 2).
        // Not set = enabled, as before. --dry-run still works to see what would be sent.
        if (! $dryRun && ! (bool) env('AUTO_REPAIR_ENABLED', true)) {
            $this->line('Auto repair is switched off on this server (AUTO_REPAIR_ENABLED=false). Nothing sent.');
            return self::SUCCESS;
        }
        $staleBefore = time() - $minutes * 60;
        $sleepSeconds = max(5, (int) $this->option('sleep-minutes')) * 60;

        $serverCommand = $this->serverCommand();
        if (! $serverCommand) {
            $this->error('No "server" command in config/mt_sms_commands.php');
            return self::FAILURE;
        }

        $recentlyRepaired = $this->recentlyRepairedIds($cooldown);

        $devices = Device::query()
            ->where('active', 1)
            ->whereNotNull('sim_number')
            ->where('sim_number', '!=', '')
            ->with('traccar')
            ->get();

        $withActiveCustomer = $this->devicesWithActiveCustomer($devices->pluck('id')->all());

        $candidates = [];
        $skipped = ['ignition_off' => 0, 'cooldown' => 0, 'inactive_user' => 0, 'gps_sleep' => 0];

        foreach ($devices as $device) {
            $traccar = $device->traccar;

            // device switched off or subscription expired: no SMS
            if (! $traccar || ! $device->active || $device->isExpired()) {
                continue;
            }

            // no active customer (stock tracker of an admin, or the customer is inactive / deleted): no SMS
            if (! isset($withActiveCustomer[$device->id])) {
                $skipped['inactive_user']++;
                continue;
            }

            if (strpos(strtolower((string) $traccar->protocol), 'gt06') !== 0) {
                continue; // the SMS commands are for GT06 / Concox trackers only
            }

            // connected: the portal shows it online (data within the online timeout)
            if ($device->getTimeoutStatus() === Device::STATUS_OFFLINE) {
                continue;
            }

            // no new GPS location for $minutes
            $gpsTime = (string) $traccar->time;
            $gpsStamp = ($gpsTime === '' || substr($gpsTime, 0, 4) === '0000') ? 0 : (int) strtotime($gpsTime);
            if ($gpsStamp > $staleBefore) {
                continue;
            }

            // GPS sleep, not a fault: the vehicle had already been standing still for $sleepSeconds at its last GPS
            // location, so the tracker switched its GPS off (SENDS,30#). A tracker that never had a location is still repaired.
            if ($gpsStamp > 0 && $this->stillAtLastFix($traccar, $gpsStamp) >= $sleepSeconds) {
                $skipped['gps_sleep']++;
                continue;
            }

            if (! $this->option('include-ignition-off') && $device->getEngineStatus() !== true) {
                $skipped['ignition_off']++;
                continue;
            }

            if (isset($recentlyRepaired[$device->id])) {
                $skipped['cooldown']++;
                continue;
            }

            $candidates[] = $device;
        }

        $this->line(sprintf(
            '%d tracker(s) connected with no GPS for %d+ min (skipped: %d without an active customer, %d parked / GPS sleeping, %d ignition off/unknown, %d repaired in the last %dh)',
            count($candidates), $minutes, $skipped['inactive_user'], $skipped['gps_sleep'], $skipped['ignition_off'], $skipped['cooldown'], $cooldown
        ));

        if (! $candidates) {
            return self::SUCCESS;
        }

        $candidates = array_slice($candidates, 0, $limit);

        $service = null;
        $admin = null;
        if (! $dryRun) {
            $admin = $this->admin();
            if (! $admin) {
                $this->error('No active admin user to send as.');
                return self::FAILURE;
            }
            try {
                $service = app(DeviceConfigService::class)->setSmsManager($this->smsSender($admin));
            } catch (\Throwable $e) {
                $this->error('No SMS gateway: ' . $e->getMessage());
                return self::FAILURE;
            }
        }

        foreach ($candidates as $device) {
            $apn = $this->apnFor($device->sim_number);
            $commands = array_values(array_filter([
                $apn ? 'APN,' . $apn . '#' : null,
                $serverCommand,
                'RESET#',
            ]));

            $line = sprintf('#%d %s (SIM %s, last GPS %s): %s',
                $device->id, $device->name, $device->sim_number, $device->traccar->time ?: 'never', implode(' | ', $commands));

            if ($dryRun) {
                $this->line('[dry-run] ' . $line);
                continue;
            }

            // check again right before sending: the device or its customer may have been switched off meanwhile
            $device->refresh();
            if (! $device->active || $device->isExpired() || ! $this->devicesWithActiveCustomer([$device->id])) {
                $this->line('skipped (device or customer inactive) ' . $line);
                continue;
            }

            try {
                // queued on the "send" queue (no send_now), like every other activation SMS
                $service->configureDevice($device->sim_number, $apn ? ['apn_name' => $apn] : [], $commands, [
                    'device' => $device,
                    'config' => (object) ['id' => null, 'brand' => 'Auto repair:', 'model' => 'no GPS update'],
                    'user'   => $admin,
                    'source' => self::SOURCE,
                ]);
                $this->line('queued ' . $line);
            } catch (\Throwable $e) {
                $this->error('failed ' . $line . ' - ' . $e->getMessage());
                \Log::warning('devices:auto_repair ' . $line . ' - ' . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }

    /**
     * Seconds the vehicle had been standing still at its last GPS location (traccar_devices.time):
     * last GPS time - last time it was seen moving (moved_at). Never seen moving = standing still the whole time.
     */
    private function stillAtLastFix($traccar, int $gpsStamp): int
    {
        $movedAt = (string) $traccar->moved_at;
        $movedStamp = ($movedAt === '' || substr($movedAt, 0, 4) === '0000') ? 0 : (int) strtotime($movedAt);

        if ($movedStamp <= 0) {
            return PHP_INT_MAX;
        }

        return max(0, $gpsStamp - $movedStamp);
    }

    /** APN of the SIM operator, from the number (01XXXXXXXXX, +8801..., 8801...); null when unknown (e.g. Teletalk) */
    public function apnFor($simNumber): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $simNumber);

        if (strlen($digits) >= 13 && substr($digits, 0, 3) === '880') {
            $digits = substr($digits, 2);   // 8801XXXXXXXXX -> 01XXXXXXXXX
        }

        if (strlen($digits) !== 11 || substr($digits, 0, 2) !== '01') {
            return null;
        }

        // 019XXXXXXXX -> "19"
        return self::OPERATOR_APN[substr($digits, 1, 2)] ?? null;
    }

    /** the SERVER,... line of "Point to MotoTrack server" in config/mt_sms_commands.php */
    private function serverCommand(): ?string
    {
        foreach (config('mt_sms_commands', []) as $items) {
            foreach ((array) ($items['server']['commands'] ?? []) as $command) {
                if (stripos($command, 'SERVER,') === 0) {
                    return $command;
                }
            }
        }

        return null;
    }

    /**
     * [device_id => true] for devices that have at least one active customer: a non-admin user who is active and
     * not deleted. Devices owned only by admins (stock) are not in it.
     */
    private function devicesWithActiveCustomer(array $deviceIds): array
    {
        $found = [];

        foreach (array_chunk($deviceIds, 1000) as $chunk) {
            DB::table('user_device_pivot')
                ->join('users', 'users.id', '=', 'user_device_pivot.user_id')
                ->whereIn('user_device_pivot.device_id', $chunk)
                ->where('users.group_id', '!=', PermissionService::GROUP_ADMIN)
                ->where('users.active', 1)
                ->whereNull('users.deleted_at')
                ->pluck('user_device_pivot.device_id')
                ->each(function ($id) use (&$found) {
                    $found[(int) $id] = true;
                });
        }

        return $found;
    }

    /** [device_id => true] for trackers already auto-repaired within the cooldown */
    private function recentlyRepairedIds(int $hours): array
    {
        if (! DeviceActivationLog::ensureTable()) {
            return [];
        }

        return DB::table(DeviceActivationLog::TABLE)
            ->where('source', self::SOURCE)
            ->where('created_at', '>=', date('Y-m-d H:i:s', time() - $hours * 3600))
            ->whereNotNull('device_id')
            ->pluck('device_id')
            ->flip()
            ->map(function () { return true; })
            ->all();
    }

    private function admin(): ?User
    {
        return User::where('group_id', PermissionService::GROUP_ADMIN)->where('active', 1)->orderBy('id')->first();
    }

    /** same gateway choice as the activation SMS (system gateway, else the admin's own, else the server gateway) */
    private function smsSender(User $admin)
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
