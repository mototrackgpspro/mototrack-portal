<?php namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;
use Tobuli\Services\DeviceDistance;
use Tobuli\Services\TrackDistance;

/**
 * ============================================================================
 * LOCKED DISTANCE JOB — DO NOT MODIFY WITHOUT EXPLICIT OWNER PERMISSION
 * ============================================================================
 * IMPORTANT NOTE FOR AI AGENTS & DEVELOPERS:
 * This command builds device_distance_hours using TrackDistance rules verified
 * in production. DO NOT alter its calculation or storage logic without
 * explicit user permission.
 * ============================================================================
 *
 * MotoTrack: keeps device_distance_hours (km per vehicle per hour, same rules as Playback) up to date.
 * Every report, the app and the odometer read their km from it (see Tobuli\Services\DeviceDistance).
 *
 * Scheduled every 5 minutes in App\Console\Kernel. Per vehicle it only reads the positions that arrived since the
 * last run (by position id), from the hour of the oldest of them - so a late upload of saved points (tracker had no
 * network) recalculates exactly the hours it belongs to.
 *
 * A vehicle seen for the first time is set up from its oldest stored position (up to 90 days back); 20 per run
 * (--new-limit), so the extra reading on the live database stays small - the whole fleet takes about 6-8 hours.
 * Until a vehicle is set up its km are calculated live (short periods) or by the old sum (long periods), so nothing
 * is missing meanwhile.
 *
 * By hand:
 *   php artisan distance:hours                         normal run
 *   php artisan distance:hours --new-limit=2000        set up every vehicle at once (takes a while)
 *   php artisan distance:hours --device=465            only one vehicle
 *   php artisan distance:hours --device=465 --since=2026-12-01   recalculate one vehicle from that date
 * Only device_distance_hours / device_distance_state are written; positions are only read.
 */
class DistanceHoursCommand extends Command
{
    protected $signature = 'distance:hours
        {--device= : Only this device id}
        {--since= : Recalculate from this date (Y-m-d) for the selected vehicles}
        {--new-limit=20 : Vehicles set up for the first time in one run}';

    protected $description = 'MotoTrack: update the km driven per vehicle per hour (same rules as Playback)';

    /** vehicles per database write (few round trips when the database is on another server) */
    const FLUSH_EVERY = 100;

    /** ...or sooner, when this many hour rows are waiting (keeps memory low while vehicles are set up) */
    const FLUSH_ROWS = 20000;

    /** oldest positions a vehicle is set up from (the clean-up keeps 90 days) */
    const MAX_DAYS_BACK = 120;

    /** pending writes: [device_id => from hour], hour rows, state rows */
    protected $pendingDeletes = [];
    protected $pendingHours = [];
    protected $pendingStates = [];

    public function handle()
    {
        if (!DeviceDistance::ready()) {
            // during a deploy the new code can start a moment before the migration has made the tables:
            // wait for the next run instead of failing (a failed job would alert the admins)
            $this->warn('Tables device_distance_hours / device_distance_state are not there yet (migrations) - skipped.');
            return 0;
        }

        $since = $this->option('since');
        if ($since !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $since)) {
            $this->error('--since must be Y-m-d');
            return 1;
        }

        $newLimit = max(0, (int) $this->option('new-limit'));
        $nowHour  = date('Y-m-d H:00:00');

        $states = DB::table(DeviceDistance::STATE_TABLE)->get()->keyBy('device_id');

        $query = Device::query()
            ->where('traccar_device_id', '>', 0)
            ->with('traccar')
            ->orderBy('id');

        if ($this->option('device')) {
            $query->where('id', (int) $this->option('device'));
        }

        $stats = ['updated' => 0, 'new' => 0, 'unchanged' => 0, 'failed' => 0, 'waiting' => 0];
        $unchanged = [];

        $query->chunk(200, function ($devices) use ($states, $since, $newLimit, $nowHour, &$stats, &$unchanged) {
            foreach ($devices as $device) {
                if (!$device->traccar) {
                    continue;
                }

                $state = $states[$device->id] ?? null;

                // the vehicle got a new tracker / Traccar record: its positions are in another table
                if ($state && (int) $state->traccar_device_id !== (int) $device->traccar_device_id) {
                    $state = null;
                }

                try {
                    if (!$state || $since) {
                        if (!$since && $stats['new'] >= $newLimit) {
                            $stats['waiting']++;
                            continue;
                        }

                        $this->setUp($device, $state, $since, $nowHour);
                        $stats['new']++;
                        continue;
                    }

                    $maxId = (int) $device->positions()->max('id');

                    if ($maxId <= (int) $state->last_position_id) {
                        $unchanged[] = (int) $device->id;
                        $stats['unchanged']++;
                        continue;
                    }

                    // the oldest of the new positions decides from which hour to recalculate
                    $oldestNew = $device->positions()
                        ->where('id', '>', (int) $state->last_position_id)
                        ->where('id', '<=', $maxId)
                        ->min('time');

                    if ($oldestNew) {
                        $this->recalculate($device, DeviceDistance::floorHour($oldestNew), $nowHour);
                    }

                    $this->saveState($device, $state, $maxId, $nowHour);
                    $stats['updated']++;
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    $this->error("device {$device->id}: " . $e->getMessage());
                }

                if (count($this->pendingStates) >= self::FLUSH_EVERY || count($this->pendingHours) >= self::FLUSH_ROWS) {
                    $this->flush();
                }
            }
        });

        $this->flush();

        // nothing new: the hours before this one are final
        foreach (array_chunk($unchanged, 1000) as $chunk) {
            DB::table(DeviceDistance::STATE_TABLE)->whereIn('device_id', $chunk)
                ->update(['computed_through' => $nowHour]);
        }

        $this->line(sprintf('updated %d, set up %d, unchanged %d, waiting to be set up %d, failed %d',
            $stats['updated'], $stats['new'], $stats['unchanged'], $stats['waiting'], $stats['failed']));

        return 0;
    }

    /** first run for a vehicle (or --since): count from its oldest stored position / that date */
    protected function setUp(Device $device, $state, ?string $since, string $nowHour): void
    {
        $maxId = (int) $device->positions()->max('id');

        if ($since) {
            $start = $since . ' 00:00:00';
        } else {
            $start = $device->positions()->min('time');

            // a broken tracker clock can store a very old time: never go back further than the clean-up keeps
            $oldest = date('Y-m-d 00:00:00', time() - self::MAX_DAYS_BACK * 86400);
            if ($start && $start < $oldest) {
                $start = $oldest;
            }
        }

        if (!$maxId || !$start) {
            // no positions yet: nothing to count, start from zero when they come
            $this->saveState($device, $state, 0, $nowHour, $state ? (float) $state->baseline_km : 0.0, $state->baseline_from ?? $nowHour);
            return;
        }

        $fromHour = DeviceDistance::floorHour($start);

        // keep what was counted before a --since date; a new vehicle starts from Traccar's counter
        if ($state && $since) {
            $baselineKm   = (float) $state->baseline_km;
            $baselineFrom = $state->baseline_from;

            if (!$baselineFrom || $baselineFrom > $fromHour) {
                // recalculating from before the first counted day: the stored hours are replaced from here
                $baselineKm   = $this->counterBefore($device, $fromHour);
                $baselineFrom = $fromHour;
            }
        } else {
            $baselineKm   = $this->counterBefore($device, $fromHour);
            $baselineFrom = $fromHour;

            // a new tracker for the vehicle: the hours of the old one are replaced
            $fromHourForDelete = '1970-01-01 00:00:00';
        }

        $this->recalculate($device, $fromHour, $nowHour, $fromHourForDelete ?? null);
        $this->saveState($device, $state, $maxId, $nowHour, $baselineKm, $baselineFrom);

        $this->line("device {$device->id}: counted from {$fromHour}");
    }

    /**
     * Traccar's own km counter just before $time (the km before the first counted hour). Its first point is
     * measured from the point before it, which is counted in the hours, so the counter of that earlier point is used.
     */
    protected function counterBefore(Device $device, string $time): float
    {
        $row = $device->positions()->where('time', '<', $time)
            ->orderBy('time', 'desc')->orderBy('id', 'desc')->toBase()->first(['other']);

        if (!$row) {
            $row = $device->positions()->where('time', '>=', $time)
                ->orderBy('time')->orderBy('id')->toBase()->first(['other']);
        }

        if ($row && preg_match('/<totaldistance>\s*([0-9.]+)\s*</i', (string) $row->other, $m)) {
            return round((float) $m[1] / 1000, 3);
        }

        return 0.0;
    }

    /** recalculates the hours from $fromHour, one day of positions at a time (little memory) */
    protected function recalculate(Device $device, string $fromHour, string $nowHour, ?string $deleteFrom = null): void
    {
        $previous = DeviceDistance::previousPoint($device, $fromHour);
        $hours = [];

        // up to tomorrow: a tracker clock a few hours ahead stores points "in the future"
        $lastDay = date('Y-m-d', strtotime($nowHour) + 86400);
        $dayStart = $fromHour;

        while (substr($dayStart, 0, 10) <= $lastDay) {
            $dayEnd = substr($dayStart, 0, 10) . ' 23:59:59';

            $rows = $device->positions()
                ->where('time', '>=', $dayStart)
                ->where('time', '<=', $dayEnd)
                ->orderBy('time')
                ->orderBy('id')
                ->toBase()
                ->get(['time', 'latitude', 'longitude', 'speed', 'valid', 'other']);

            if ($rows->count()) {
                foreach (TrackDistance::hourly($rows, $previous) as $hour => $v) {
                    $hours[$hour] = $v;
                }

                // the last point with a GPS fix of the day starts the next day
                for ($i = $rows->count() - 1; $i >= 0; $i--) {
                    if (TrackDistance::usable($rows[$i])) {
                        $previous = $rows[$i];
                        break;
                    }
                }
            }

            $dayStart = date('Y-m-d 00:00:00', strtotime(substr($dayStart, 0, 10)) + 86400 + 3600);
        }

        foreach ($hours as $hour => $v) {
            $this->pendingHours[] = [
                'device_id' => (int) $device->id,
                'hour'      => $hour,
                'drive_km'  => round($v['drive'], 3),
                'gap_km'    => round($v['gap'], 3),
                'points'    => $v['points'],
            ];
        }

        $this->pendingDeletes[(int) $device->id] = $deleteFrom ?: $fromHour;
    }

    protected function saveState(Device $device, $state, int $maxId, string $nowHour, ?float $baselineKm = null, ?string $baselineFrom = null): void
    {
        $this->pendingStates[(int) $device->id] = [
            'device_id'         => (int) $device->id,
            'traccar_device_id' => (int) $device->traccar_device_id,
            'last_position_id'  => $maxId,
            'computed_through'  => $nowHour,
            'baseline_km'       => $baselineKm !== null ? $baselineKm : (float) ($state->baseline_km ?? 0),
            'baseline_from'     => $baselineKm !== null ? $baselineFrom : ($state->baseline_from ?? null),
            'updated_at'        => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Writes the pending vehicles: old hours deleted and new ones inserted in one transaction, then their state
     * (so a vehicle whose hours were not saved is calculated again next run).
     */
    protected function flush(): void
    {
        if (!$this->pendingStates && !$this->pendingDeletes) {
            return;
        }

        $deletes = $this->pendingDeletes;
        $hours   = $this->pendingHours;
        $states  = array_values($this->pendingStates);

        $this->pendingDeletes = $this->pendingHours = $this->pendingStates = [];

        try {
            DB::transaction(function () use ($deletes, $hours) {
                if ($deletes) {
                    DB::table(DeviceDistance::HOURS_TABLE)->where(function ($q) use ($deletes) {
                        foreach ($deletes as $deviceId => $from) {
                            $q->orWhere(function ($q) use ($deviceId, $from) {
                                $q->where('device_id', $deviceId)->where('hour', '>=', $from);
                            });
                        }
                    })->delete();
                }

                // upsert, not insert: a manual run at the same time as the scheduled one writes the same rows
                foreach (array_chunk($hours, 500) as $chunk) {
                    DB::table(DeviceDistance::HOURS_TABLE)->upsert($chunk, ['device_id', 'hour'], ['drive_km', 'gap_km', 'points']);
                }
            });

            foreach (array_chunk($states, 500) as $chunk) {
                DB::table(DeviceDistance::STATE_TABLE)->upsert($chunk, ['device_id'], [
                    'traccar_device_id', 'last_position_id', 'computed_through', 'baseline_km', 'baseline_from', 'updated_at',
                ]);
            }
        } catch (\Throwable $e) {
            // their state is not saved, so these vehicles are simply calculated again next run
            $this->error('write failed for ' . count($states) . ' vehicles (done again next run): ' . $e->getMessage());
        }
    }
}
