<?php namespace Tobuli\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tobuli\Entities\Device;

/**
 * MotoTrack: km of a vehicle for any period, by the rules of TrackDistance (same as Playback).
 *
 * Finished hours come from device_distance_hours (kept up to date every 5 min by "php artisan distance:hours" and
 * never deleted, so old reports and the odometer do not change when the 90-day clean-up removes old positions).
 * Everything after the last finished hour (normally only the current hour), and every vehicle the job has not
 * set up yet, is calculated live from the positions, so a report shows the same km as Playback right now.
 *
 * Times are stored (Bangladesh) times 'Y-m-d H:i:s', the same as positions.time; $from and $to are both included.
 */
class DeviceDistance
{
    const HOURS_TABLE = 'device_distance_hours';
    const STATE_TABLE = 'device_distance_state';

    /**
     * Safety for the live site: a live calculation reads every position of the period. Longer than this, a vehicle
     * the job has not set up yet (first hours after the update) or a stalled job falls back to the old per-hour
     * SUM(positions.distance), so a 62-day report of every vehicle can never read millions of points at once.
     */
    const LIVE_MAX_SECONDS = 2 * 86400;

    /** @var bool|null */
    protected static $ready = null;

    /** device_id => state row|false (loaded once per request) */
    protected $states = [];

    /** device_id => [hour => ['drive' => km, 'gap' => km]] for the preloaded range */
    protected $preloaded = [];
    protected $preloadRange = null;

    /** device_id => total stored km (< computed_through), loaded in bulk by preloadOdometer() */
    protected $preloadedOdometer = [];

    public static function instance(): self
    {
        static $instance = null;

        return $instance ?: ($instance = new self());
    }

    /** the two tables exist (false before the migration has run: then everything is calculated live) */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::hasTable(self::HOURS_TABLE) && Schema::hasTable(self::STATE_TABLE);
            } catch (\Throwable $e) {
                self::$ready = false;
            }
        }

        return self::$ready;
    }

    /**
     * Loads the states and the stored hours of many vehicles in two queries (reports listing every vehicle).
     */
    public function preload(array $deviceIds, string $from, string $to): void
    {
        $deviceIds = array_values(array_unique(array_map('intval', $deviceIds)));

        if (!$deviceIds || !self::ready()) {
            return;
        }

        try {
            foreach (array_chunk($deviceIds, 1000) as $chunk) {
                foreach (DB::table(self::STATE_TABLE)->whereIn('device_id', $chunk)->get() as $state) {
                    $this->states[(int) $state->device_id] = $state;
                }

                foreach ($chunk as $id) {
                    if (!isset($this->states[$id])) {
                        $this->states[$id] = false;
                    }
                    $this->preloaded[$id] = [];
                }

                $rows = DB::table(self::HOURS_TABLE)
                    ->whereIn('device_id', $chunk)
                    ->where('hour', '>=', self::floorHour($from))
                    ->where('hour', '<=', $to)
                    ->get(['device_id', 'hour', 'drive_km', 'gap_km']);

                foreach ($rows as $row) {
                    $this->preloaded[(int) $row->device_id][(string) $row->hour] = [
                        'drive' => (float) $row->drive_km,
                        'gap'   => (float) $row->gap_km,
                    ];
                }
            }

            $this->preloadRange = [self::floorHour($from), $to];
        } catch (\Throwable $e) {
            $this->preloaded = [];
            $this->preloadRange = null;
        }
    }

    /**
     * Loads the states and total stored km of many vehicles in two queries (bulk device lists / ERP API),
     * so odometerKm($device, false) needs zero per-device queries.
     */
    public function preloadOdometer(array $deviceIds): void
    {
        $deviceIds = array_values(array_unique(array_map('intval', $deviceIds)));

        if (!$deviceIds || !self::ready()) {
            return;
        }

        try {
            foreach (array_chunk($deviceIds, 1000) as $chunk) {
                foreach (DB::table(self::STATE_TABLE)->whereIn('device_id', $chunk)->get() as $state) {
                    $this->states[(int) $state->device_id] = $state;
                }

                foreach ($chunk as $id) {
                    if (!isset($this->states[$id])) {
                        $this->states[$id] = false;
                    }
                    $this->preloadedOdometer[$id] = 0.0;
                }

                $rows = DB::table(self::HOURS_TABLE . ' as h')
                    ->join(self::STATE_TABLE . ' as s', 's.device_id', '=', 'h.device_id')
                    ->whereIn('h.device_id', $chunk)
                    ->whereNotNull('s.computed_through')
                    ->whereColumn('h.hour', '<', 's.computed_through')
                    ->groupBy('h.device_id')
                    ->selectRaw('h.device_id, SUM(h.drive_km + h.gap_km) AS km')
                    ->get();

                foreach ($rows as $row) {
                    $this->preloadedOdometer[(int) $row->device_id] = (float) $row->km;
                }
            }
        } catch (\Throwable $e) {
            // non-preloaded devices will fall back normally
        }
    }

    public function hasPreloadedOdometer(int $deviceId): bool
    {
        return array_key_exists($deviceId, $this->preloadedOdometer);
    }

    /**
     * ['Y-m-d H:00:00' => ['drive' => km, 'gap' => km], ...] of $device from $from to $to.
     */
    public function hourly(Device $device, string $from, string $to): array
    {
        if (!$device->traccar || $from > $to) {
            return [];
        }

        $state   = $this->state((int) $device->id);
        $through = $state && $state->computed_through && (int) $state->traccar_device_id === (int) $device->traccar_device_id
            ? (string) $state->computed_through
            : null;

        $result = [];
        $live   = [];

        // whole hours inside the period that the job has finished
        $fullStart = self::ceilHour($from);
        $fullEnd   = self::floorHour(date('Y-m-d H:i:s', strtotime($to) + 1));   // exclusive

        if ($through && $through < $fullEnd) {
            $fullEnd = $through;
        }

        if ($through && $fullStart < $fullEnd) {
            $result = $this->storedHours((int) $device->id, $fullStart, $fullEnd);

            if ($from < $fullStart) {
                $live[] = [$from, date('Y-m-d H:i:s', strtotime($fullStart) - 1)];
            }
            if ($fullEnd <= $to) {
                $live[] = [$fullEnd, $to];
            }
        } else {
            $live[] = [$from, $to];
        }

        foreach ($live as list($a, $b)) {
            $segment = strtotime($b) - strtotime($a) > self::LIVE_MAX_SECONDS
                ? $this->legacyHourly($device, $a, $b)
                : $this->liveHourly($device, $a, $b);

            foreach ($segment as $hour => $v) {
                if (!isset($result[$hour])) {
                    $result[$hour] = ['drive' => 0.0, 'gap' => 0.0];
                }
                $result[$hour]['drive'] += $v['drive'];
                $result[$hour]['gap']   += $v['gap'];
            }
        }

        $factor = self::factor((int) $device->id);

        if ($factor != 1.0) {
            foreach ($result as &$v) {
                $v = ['drive' => $v['drive'] * $factor, 'gap' => $v['gap'] * $factor];
            }
            unset($v);
        }

        ksort($result);

        return $result;
    }

    /** the vehicle's km correction (config/distance_correction.php), 1.0 = none */
    public static function factor(int $deviceId): float
    {
        // no config without a booted app (unit tests)
        $factor = app()->bound('config') ? (float) config('distance_correction.' . $deviceId, 1) : 1.0;

        return $factor > 0 ? $factor : 1.0;
    }

    /** ['Y-m-d H:00:00' => km (driving + gaps)] - the shape the reports used for SUM(distance) per hour */
    public function hourlyKm(Device $device, string $from, string $to): array
    {
        $out = [];

        foreach ($this->hourly($device, $from, $to) as $hour => $v) {
            $out[$hour] = round($v['drive'] + $v['gap'], 3);
        }

        return $out;
    }

    /** ['Y-m-d' => ['km' => total, 'gap_km' => part of it in GPS gaps]] */
    public function daily(Device $device, string $from, string $to): array
    {
        $days = [];

        foreach ($this->hourly($device, $from, $to) as $hour => $v) {
            $day = substr($hour, 0, 10);

            if (!isset($days[$day])) {
                $days[$day] = ['km' => 0.0, 'gap_km' => 0.0];
            }

            $days[$day]['km']     += $v['drive'] + $v['gap'];
            $days[$day]['gap_km'] += $v['gap'];
        }

        foreach ($days as &$d) {
            $d['km']     = round($d['km'], 2);
            $d['gap_km'] = round($d['gap_km'], 2);
        }
        unset($d);

        return $days;
    }

    /** ['km' => total, 'gap_km' => part of it in GPS gaps] */
    public function total(Device $device, string $from, string $to): array
    {
        $km = 0.0;
        $gap = 0.0;

        foreach ($this->hourly($device, $from, $to) as $v) {
            $km  += $v['drive'] + $v['gap'];
            $gap += $v['gap'];
        }

        return ['km' => round($km, 2), 'gap_km' => round($gap, 2)];
    }

    /**
     * km between $winFrom and $winTo ('H:i') of every day from $dateFrom to $dateTo ('Y-m-d') - the reports'
     * "time of day" filter (for example 06:00 - 12:00 on each day of the range).
     */
    public function windowKm(Device $device, string $dateFrom, string $dateTo, string $winFrom, string $winTo): float
    {
        if ($winFrom === '00:00' && $winTo === '23:59') {
            return $this->total($device, $dateFrom . ' 00:00:00', $dateTo . ' 23:59:59')['km'];
        }

        $km = 0.0;

        for ($day = $dateFrom; $day <= $dateTo; $day = date('Y-m-d', strtotime($day) + 86400 + 3600)) {
            $km += $this->total($device, $day . ' ' . $winFrom . ':00', $day . ' ' . $winTo . ($winTo === '23:59' ? ':59' : ':00'))['km'];
        }

        return round($km, 2);
    }

    /** km since 00:00 today (stored time) */
    public function todayKm(Device $device): float
    {
        return $this->total($device, date('Y-m-d 00:00:00'), date('Y-m-d H:i:s'))['km'];
    }

    /**
     * Total km since the tracker was installed (GPS odometer): Traccar's counter up to the first day the job
     * counted (this also covers the history the 90-day clean-up already removed), plus every hour since, by the
     * rules above. Before the job has set the vehicle up, Traccar's counter.
     */
    public function odometerKm(Device $device, bool $includeLive = true): float
    {
        if (!$device->traccar) {
            return 0.0;
        }

        $deviceId = (int) $device->id;
        $state = $this->state($deviceId);

        if (!$state || !$state->computed_through || (int) $state->traccar_device_id !== (int) $device->traccar_device_id) {
            return round((float) $device->getParameter('totaldistance') / 1000, 2);
        }

        if (array_key_exists($deviceId, $this->preloadedOdometer)) {
            $stored = $this->preloadedOdometer[$deviceId];
        } else {
            try {
                $stored = (float) DB::table(self::HOURS_TABLE)
                    ->where('device_id', $deviceId)
                    ->where('hour', '<', $state->computed_through)
                    ->sum(DB::raw('drive_km + gap_km'));
            } catch (\Throwable $e) {
                return round((float) $device->getParameter('totaldistance') / 1000, 2);
            }
        }

        $live = 0.0;
        if ($includeLive) {
            $now  = date('Y-m-d H:i:s');
            $live = $state->computed_through <= $now ? $this->total($device, $state->computed_through, $now)['km'] : 0.0;
        }

        return round((float) $state->baseline_km + $stored * self::factor($deviceId) + $live, 2);
    }

    /** the date the odometer counts from (first day the job counted), or null */
    public function countingSince(Device $device): ?string
    {
        $state = $this->state((int) $device->id);

        return $state && $state->baseline_from ? substr((string) $state->baseline_from, 0, 10) : null;
    }

    // ------------------------------------------------------------------ internals

    protected function state(int $deviceId)
    {
        if (!array_key_exists($deviceId, $this->states)) {
            $this->states[$deviceId] = false;

            if (self::ready()) {
                try {
                    $this->states[$deviceId] = DB::table(self::STATE_TABLE)->where('device_id', $deviceId)->first() ?: false;
                } catch (\Throwable $e) {
                    $this->states[$deviceId] = false;
                }
            }
        }

        return $this->states[$deviceId] ?: null;
    }

    /** stored hours from $start (included) to $end (excluded) */
    protected function storedHours(int $deviceId, string $start, string $end): array
    {
        $out = [];

        if ($this->preloadRange && isset($this->preloaded[$deviceId])
            && $start >= $this->preloadRange[0] && $end <= date('Y-m-d H:i:s', strtotime($this->preloadRange[1]) + 1)) {
            foreach ($this->preloaded[$deviceId] as $hour => $v) {
                if ($hour >= $start && $hour < $end) {
                    $out[$hour] = $v;
                }
            }

            return $out;
        }

        $rows = DB::table(self::HOURS_TABLE)
            ->where('device_id', $deviceId)
            ->where('hour', '>=', $start)
            ->where('hour', '<', $end)
            ->get(['hour', 'drive_km', 'gap_km']);

        foreach ($rows as $row) {
            $out[(string) $row->hour] = ['drive' => (float) $row->drive_km, 'gap' => (float) $row->gap_km];
        }

        return $out;
    }

    /** km per hour calculated from the positions from $from to $to (both included) */
    public function liveHourly(Device $device, string $from, string $to): array
    {
        try {
            $previous = self::previousPoint($device, $from);

            $rows = $device->positions()
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->orderBy('time')
                ->orderBy('id')
                ->toBase()
                ->get(['time', 'latitude', 'longitude', 'speed', 'valid', 'other']);
        } catch (\Throwable $e) {
            return [];
        }

        return TrackDistance::hourly($rows, $previous);
    }

    /**
     * The old calculation (per-hour SUM of positions.distance, valid points), only as the fallback described at
     * LIVE_MAX_SECONDS: one aggregate query instead of reading the points.
     */
    protected function legacyHourly(Device $device, string $from, string $to): array
    {
        try {
            $rows = $device->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->selectRaw('DATE_FORMAT(time, "%Y-%m-%d %H:00:00") AS h, SUM(distance) AS km')
                ->groupBy('h')
                ->toBase()
                ->get();
        } catch (\Throwable $e) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row->h] = ['drive' => (float) $row->km, 'gap' => 0.0];
        }

        return $out;
    }

    /** the last point with coordinates before $time (the start of the first step of a period) */
    public static function previousPoint(Device $device, string $time)
    {
        // MotoTrack: the last point WITH a GPS fix - distance is measured only between such points (TrackDistance)
        return $device->positions()
            ->where('time', '<', $time)
            ->where('valid', '>', 0)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereRaw('NOT (latitude = 0 AND longitude = 0)')
            ->orderBy('time', 'desc')
            ->orderBy('id', 'desc')
            ->toBase()
            ->first(['time', 'latitude', 'longitude', 'speed', 'valid', 'other']);
    }

    public static function floorHour(string $time): string
    {
        return date('Y-m-d H:00:00', strtotime($time));
    }

    public static function ceilHour(string $time): string
    {
        $ts = strtotime($time);
        $floor = strtotime(date('Y-m-d H:00:00', $ts));

        return date('Y-m-d H:00:00', $floor === $ts ? $ts : $floor + 3600);
    }
}
