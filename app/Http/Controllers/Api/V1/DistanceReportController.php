<?php namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use CustomFacades\GeoLocation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

class DistanceReportController extends Controller
{
    /**
     * Monthly distance overview: km of each vehicle for each day of a period (the web "Monthly Distance
     * Overview"). The period is a date range with a time window, in the user's time zone:
     *
     *   device_id            one vehicle (empty / 0 = all vehicles)
     *   search_phrase        vehicle name or plate
     *   from_date, to_date   Y-m-d (also from_day / from_month / from_year and to_day ... as the web page)
     *   from_time, to_time   H:i (default 00:00 and 23:59)
     *   month                Y-m, older apps: that whole month
     *   limit, page          paging of the vehicles
     *
     * Without any date the period is today only, like the web page. At most 62 days.
     */
    public function monthly()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $limit    = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        // ---- period in the user's time zone ----
        $today = \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');
        $month = request('month');

        $fromInput = $this->monthlyYmd(request('from_date'))
            ?: $this->monthlyYmdParts('from');
        $toInput = $this->monthlyYmd(request('to_date'))
            ?: $this->monthlyYmdParts('to');

        if (!$fromInput && !$toInput && $month && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            // older apps: ?month=YYYY-MM is that whole month
            $fromInput = $month . '-01';
            $toInput   = Carbon::parse($fromInput)->endOfMonth()->format('Y-m-d');
        }

        $fromDay = Carbon::parse($fromInput ?: ($toInput ?: $today))->startOfDay();
        $toDay   = Carbon::parse($toInput ?: ($fromInput ?: $today))->startOfDay();

        if ($fromDay->gt($toDay)) {
            list($fromDay, $toDay) = [$toDay, $fromDay];
        }

        $maxDays = 62;
        if ($fromDay->diffInDays($toDay) >= $maxDays) {
            $fromDay = $toDay->copy()->subDays($maxDays - 1);
        }

        $fromTime = $this->monthlyClock(request('from_time'), '00:00');
        $toTime   = $this->monthlyClock(request('to_time'), '23:59');

        $utcFrom = \App\Support\ReportTime::from($fromDay->format('Y-m-d') . ' ' . $fromTime . ':00');
        $utcTo   = \App\Support\ReportTime::from($toDay->format('Y-m-d') . ' ' . $toTime . ':59');

        // columns: every date of the period
        $dates = [];
        for ($d = $fromDay->copy(); $d->lte($toDay); $d->addDay()) {
            $dates[] = $d->format('Y-m-d');
        }

        // vehicles: sorted by name like the web report, then filtered
        $allDevices = $this->user->accessibleDevices()->with('traccar')
            ->get(['id', 'name', 'plate_number', 'traccar_device_id'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $list = $allDevices;

        if ($search) {
            $list = $list->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            })->values();
        }

        if ($deviceId) {
            $list = $list->where('id', $deviceId)->values();
        }

        // km per vehicle per local date (hourly SQL groups -> local date, so a day follows the user's time zone)
        $perDevice = [];
        $totals    = [];
        $dayTotals = array_fill_keys($dates, 0);

        // MotoTrack: km by the same rules as Playback (Tobuli\Services\DeviceDistance), not SUM(positions.distance)
        \Tobuli\Services\DeviceDistance::instance()->preload($list->pluck('id')->all(), $utcFrom, $utcTo);

        foreach ($list as $device) {
            $dayKm = [];

            if ($device->traccar) {
                // same cache key / format as the web report, so both share the aggregates
                $cacheKey = 'distance-report:monthly:v2:' . $this->user->id . ':' . $device->id . ':'
                    . sha1(json_encode([$device->traccar_device_id, $utcFrom, $utcTo]));

                $rows = $this->reportRemember($cacheKey, 60, function () use ($device, $utcFrom, $utcTo) {
                    try {
                        return \Tobuli\Services\DeviceDistance::instance()->hourlyKm($device, $utcFrom, $utcTo);
                    } catch (\Exception $e) {
                        // a failed query must not be cached as an empty report
                        return null;
                    }
                });

                foreach ($rows ?? [] as $hour => $km) {
                    $local = \App\Support\ReportTime::show($hour, 'Y-m-d');
                    if (!isset($dayTotals[$local])) continue;
                    $dayKm[$local] = ($dayKm[$local] ?? 0) + (float) $km;
                }

                foreach ($dayKm as $k => $v) {
                    $dayKm[$k] = round($v, 2);
                    $dayTotals[$k] += $dayKm[$k];
                }
            }

            $perDevice[$device->id] = $dayKm;
            $totals[$device->id]    = round(array_sum($dayKm), 2);
        }

        // totals over every vehicle of the filter (not just the current page)
        $dayTotalsByDay = [];
        $dateTotals     = [];
        foreach ($dates as $i => $date) {
            $dayTotalsByDay[$i + 1] = round($dayTotals[$date], 2);
            $dateTotals[$date]      = round($dayTotals[$date], 2);
        }
        $fleetTotal = round(array_sum($totals), 2);

        $page  = Paginator::resolveCurrentPage();
        $items = new LengthAwarePaginator(
            $list->slice(($page - 1) * $limit, $limit)->values(), $list->count(), $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $rows = [];

        foreach ($items as $device) {
            $dayKm = $perDevice[$device->id] ?? [];

            $rowDays = [];
            $byDate  = [];
            foreach ($dates as $i => $date) {
                $rowDays[$i + 1] = $dayKm[$date] ?? 0;
                $byDate[$date]   = $dayKm[$date] ?? 0;
            }

            $rows[] = [
                'device_id'    => (int)$device->id,
                'name'         => $device->name,
                'plate_number' => $device->plate_number,
                'days'         => $rowDays,   // by position in `dates` (1..N), kept for older apps
                'by_date'      => $byDate,    // by date, Y-m-d
                'total'        => $totals[$device->id] ?? 0,
            ];
        }

        $days = [];
        for ($day = 1; $day <= count($dates); $day++) {
            $days[] = $day;
        }

        $months = [];
        $year   = Carbon::now()->year;
        for ($number = 1; $number <= 12; $number++) {
            $date = Carbon::create($year, $number, 1);

            $months[] = [
                'value' => $date->format('Y-m'),
                'label' => $date->format('M Y'),
            ];
        }

        $devicesList    = $allDevices;
        $selectedDevice = $deviceId ? $devicesList->where('id', $deviceId)->first() : null;

        $label = $fromDay->isSameDay($toDay)
            ? $fromDay->format('d M Y')
            : ($fromDay->format('Y-m') === $toDay->format('Y-m')
                ? ($fromDay->day == 1 && $toDay->day == $toDay->daysInMonth
                    ? $fromDay->format('F Y')
                    : $fromDay->format('d') . ' – ' . $toDay->format('d M Y'))
                : $fromDay->format('d M Y') . ' – ' . $toDay->format('d M Y'));

        return response()->json([
            'status' => 1,
            'month'  => $fromDay->format('Y-m'),
            'days'   => $days,
            'dates'  => $dates,
            'months' => $months,
            'period' => [
                'from_date' => $fromDay->format('Y-m-d'),
                'to_date'   => $toDay->format('Y-m-d'),
                'from_time' => $fromTime,
                'to_time'   => $toTime,
                'days'      => count($dates),
                'label'     => $label,
            ],
            'distance_unit'   => 'km',
            'vehicles_count'  => $list->count(),
            'generated_at'    => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $rows,
            // km of all vehicles in the filter, per position in `dates` (1..N), per date and for the whole period
            'day_totals'      => $dayTotalsByDay,
            'date_totals'     => $dateTotals,
            'fleet_total'     => $fleetTotal,
        ]);
    }

    /** 'Y-m-d' when the text is a real date, else null. */
    private function monthlyYmd($value)
    {
        $value = trim((string) $value);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d') === $value ? $value : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /** The web page's from_day / from_month / from_year (or to_*) as 'Y-m-d', or null when not all are sent. */
    private function monthlyYmdParts($prefix)
    {
        $day   = (int) request($prefix . '_day', 0);
        $month = (int) request($prefix . '_month', 0);
        $year  = (int) request($prefix . '_year', 0);

        if (!$day || !$month || !$year || $year < 2000 || $year > 2100 || $month > 12) {
            return null;
        }

        $day = min($day, Carbon::create($year, $month, 1)->daysInMonth);

        return Carbon::create($year, $month, $day)->format('Y-m-d');
    }

    /** 'H:i' when the text is a real clock time, else the default. */
    private function monthlyClock($value, $default)
    {
        $value = trim((string) $value);

        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $match)) {
            return $default;
        }

        return sprintf('%02d:%s', (int) $match[1], $match[2]);
    }

    public function hourly()
    {
        $search  = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $limit   = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        // ---- same calculation as the web hourly report: the range is in the user's time zone ----
        // New inputs (as the web page): from_date, to_date and a time_range of every day.
        // Older apps send date_from / date_to as "Y-m-d H:i": one continuous range.
        $today      = \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');
        $timeRanges = [
            '00:00-23:59' => '00:00 - 23:59',
            '00:00-06:00' => '00:00 - 06:00',
            '06:00-12:00' => '06:00 - 12:00',
            '12:00-18:00' => '12:00 - 18:00',
            '18:00-23:59' => '18:00 - 23:59',
        ];
        $hourWindow = null; // [first hour, last hour + 1] of every day, only with time_range

        if (request('from_date') || request('time_range')) {
            $date   = $this->monthlyYmd(request('from_date')) ?: $today;
            $toDate = $this->monthlyYmd(request('to_date')) ?: $date;

            if ($date > $toDate) {
                list($date, $toDate) = [$toDate, $date];
            }

            $timeRange = request('time_range', '00:00-23:59');
            if (!isset($timeRanges[$timeRange])) $timeRange = '00:00-23:59';
            list($winFrom, $winTo) = explode('-', $timeRange);

            $hourWindow = [(int) substr($winFrom, 0, 2), $winTo === '23:59' ? 24 : (int) substr($winTo, 0, 2)];
            $from = Carbon::parse($date . ' ' . $winFrom);
            $to   = Carbon::parse($toDate . ' ' . $winTo);
            $operating = $timeRanges[$timeRange];
        } else {
            $from = Carbon::parse(request('date_from', $today . ' 00:00'));
            $to   = Carbon::parse(request('date_to', $today . ' 23:59'));
            $operating = $from->format('H:i') . ' - ' . $to->format('H:i');
        }

        if ($to < $from) {
            $tmp  = $from;
            $from = $to;
            $to   = $tmp;
        }

        $maxDays = 62;
        if ($from->diffInDays($to) >= $maxDays) {
            $from = $to->copy()->subDays($maxDays - 1)->startOfDay();
        }

        $utcFrom = \App\Support\ReportTime::from($from->format('Y-m-d H:i:00'));
        $utcTo   = \App\Support\ReportTime::from($to->format('Y-m-d H:i:59'));

        $allDevices = $this->user->accessibleDevices()
            ->get(['id', 'name', 'plate_number', 'traccar_device_id'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $devicesList = $allDevices;

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            })->values();
        }

        $dropdownList   = $devicesList;
        $selectedDevice = $deviceId ? $allDevices->firstWhere('id', $deviceId) : null;

        if ($deviceId) {
            $devicesList = $devicesList->where('id', $deviceId)->values();
        }

        // hour key (user's local time "Y-m-d H:00:00") => km / max / min, summed over the vehicles
        // (no vehicle selected = all vehicles together, like the web report)
        $hours = [];

        // MotoTrack: the stored km hours of every listed vehicle in one query (Tobuli\Services\DeviceDistance)
        \Tobuli\Services\DeviceDistance::instance()->preload($devicesList->pluck('id')->all(), $utcFrom, $utcTo);

        foreach ($devicesList as $device) {
            if (!$device->traccar)
                continue;

            try {
                // same cache key / format as the web report
                $cacheKey = 'distance-report:hourly:v2:' . $this->user->id . ':' . $device->id . ':'
                    . sha1(json_encode([$device->traccar_device_id, $utcFrom, $utcTo]));
                $rows = $this->reportRemember($cacheKey, 60, function () use ($device, $utcFrom, $utcTo) {
                    // MotoTrack: km by the same rules as Playback (Tobuli\Services\DeviceDistance); speeds from the positions
                    $kmByHour = \Tobuli\Services\DeviceDistance::instance()->hourlyKm($device, $utcFrom, $utcTo);

                    $rows = $device->positions()
                        ->where('valid', '>', 0)
                        ->where('time', '>=', $utcFrom)
                        ->where('time', '<=', $utcTo)
                        ->selectRaw('DATE_FORMAT(time, "%Y-%m-%d %H:00:00") AS h, MAX(speed) AS mx, MIN(speed) AS mn')
                        ->groupBy('h')
                        ->orderBy('h')
                        ->toBase()->get()->all();

                    $seen = [];
                    foreach ($rows as $row) {
                        $row->km = $kmByHour[$row->h] ?? 0;
                        $seen[$row->h] = true;
                    }

                    // an hour with km but no valid point of its own (same km as the Monthly report and Playback)
                    foreach ($kmByHour as $h => $km) {
                        if (!isset($seen[$h]) && $km > 0) {
                            $rows[] = (object) ['h' => $h, 'mx' => 0, 'mn' => 0, 'km' => $km];
                        }
                    }

                    usort($rows, function ($a, $b) { return strcmp($a->h, $b->h); });

                    return $rows;
                });
            } catch (\Exception $e) {
                $rows = [];
            }

            foreach ($rows as $row) {
                $mx = round((float) $row->mx, 2);
                $mn = round((float) $row->mn, 2);
                // an hour without speed still counts when the vehicle moved while the tracker was offline
                if ($mx == 0 && $mn == 0 && (float) $row->km <= 0) continue;

                $key = \App\Support\ReportTime::show($row->h, 'Y-m-d H:00:00');

                if ($hourWindow) {
                    $hour = (int) substr($key, 11, 2);
                    if ($hour < $hourWindow[0] || $hour >= $hourWindow[1]) continue;
                }

                if (!isset($hours[$key])) {
                    $hours[$key] = ['km' => 0, 'max' => 0, 'min' => null];
                }

                $hours[$key]['km']  += (float) $row->km;
                $hours[$key]['max']  = max($hours[$key]['max'], $mx);
                $hours[$key]['min']  = is_null($hours[$key]['min']) ? $mn : min($hours[$key]['min'], $mn);
            }
        }

        ksort($hours);
        foreach ($hours as &$h) {
            $h['km']  = round($h['km'], 2);
            $h['min'] = (float) $h['min'];
        }
        unset($h);

        $hourKeys = array_keys($hours);

        $page    = Paginator::resolveCurrentPage();
        $perPage = $limit;
        $total   = count($hourKeys);
        $slice   = array_slice($hourKeys, ($page - 1) * $perPage, $perPage);

        $items = new LengthAwarePaginator(
            $slice, $total, $perPage, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $sumKm = round(array_sum(array_column($hours, 'km')), 2);
        $totals = [
            'distance' => $sumKm,
            'max'      => $hours ? max(array_column($hours, 'max')) : 0,
            'min'      => $hours ? min(array_column($hours, 'min')) : 0,
        ];

        $devicesCount = $devicesList->count();

        $itemsRows = [];

        foreach ($items as $hourKey) {
            $hourData = isset($hours[$hourKey]) ? $hours[$hourKey] : null;
            if (!$hourData) continue;
            $start    = Carbon::parse($hourKey);
            $end      = $start->copy()->addHour();

            $itemsRows[] = [
                'hour'       => $hourKey,
                'date'       => $start->format('Y-m-d'),
                'km'         => $hourData['km'],
                'hour_start' => $start->format('h:i A'),
                'hour_end'   => $end->format('h:i A'),
                'max_speed'  => $hourData['max'],
                'min_speed'  => $hourData['min'],
            ];
        }

        return response()->json([
            'status' => 1,
            'from'   => $from->format('Y-m-d H:i'),
            'to'     => $to->format('Y-m-d H:i'),
            'sum_km' => $sumKm,
            'devices_count'   => $devicesCount,
            'devices_list'    => $this->formatDevicesList($dropdownList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $itemsRows,
            // totals over the whole range (all pages), like the summary cards on the web report
            'totals'          => $totals,
            'summary'         => [
                'vehicles'   => $devicesCount,
                'distance'   => $sumKm,
                'avg_hourly' => $total ? round($sumKm / $total, 2) : 0,
                'operating'  => $operating,
                'max_speed'  => $totals['max'],
            ],
            'generated_at'    => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
        ]);
    }

    /**
     * Daily activity: one row per day the vehicle moved, with the km, first and last position time and the
     * duration between them. Same rules as the web report (reports/distance-report/daily):
     *
     *   device_id    vehicle (default: the first one)
     *   start_date   Y-m-d, user time zone (default: 6 days ago)       } also accepted as
     *   end_date     Y-m-d, user time zone (default: today)            } date_from / date_to "Y-m-d H:i"
     *   start_time   H:i (default 00:00)
     *   end_time     H:i (default 23:59)
     *   month        Y-m, older apps: the whole month
     *   limit, page  paging of the day rows (default 25, max 1000)
     *
     * The range is at most 62 days. Days follow the user's time zone.
     */
    public function daily()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $limit    = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $today = \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');
        $month = request('month');

        // older apps send date_from / date_to as "Y-m-d H:i"
        $fromInput = (string) request('date_from', '');
        $toInput   = (string) request('date_to', '');
        $startInput = request('start_date') ?: substr($fromInput, 0, 10);
        $endInput   = request('end_date') ?: substr($toInput, 0, 10);

        if (!$startInput && $month && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $startDate = $month . '-01';
            $endDate   = Carbon::parse($startDate)->endOfMonth()->format('Y-m-d');
        } else {
            $startDate = $this->dailyYmd($startInput) ?: Carbon::parse($today)->subDays(6)->format('Y-m-d');
            $endDate   = $this->dailyYmd($endInput) ?: $today;
        }

        if ($startDate > $endDate) {
            list($startDate, $endDate) = [$endDate, $startDate];
        }

        $maxDays = 62;
        if (Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) >= $maxDays) {
            $startDate = Carbon::parse($endDate)->subDays($maxDays - 1)->format('Y-m-d');
        }

        $startTime = $this->dailyClock(request('start_time') ?: substr($fromInput, 11, 5), '00:00');
        $endTime   = $this->dailyClock(request('end_time') ?: substr($toInput, 11, 5), '23:59');

        $utcFrom = \App\Support\ReportTime::from($startDate . ' ' . $startTime . ':00');
        $utcTo   = \App\Support\ReportTime::from($endDate . ' ' . $endTime . ':59');

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'traccar_device_id']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int) $deviceId)->first() : $devicesList->first();

        $rows = [];

        if ($selectedDevice && $selectedDevice->traccar) {
            $minMoveSpeed = \Tobuli\Services\TrackDistance::MIN_SPEED_KMH;
            try {
                // hourly groups, then local days (so a day follows the user's time zone); first / last moving time per day
                $hours = $selectedDevice->positions()
                    ->where('valid', '>', 0)
                    ->where('time', '>=', $utcFrom)
                    ->where('time', '<=', $utcTo)
                    ->selectRaw(
                        'DATE_FORMAT(time, "%Y-%m-%d %H:00:00") AS h, '
                        . 'MIN(CASE WHEN speed >= ? THEN time END) AS move_start, '
                        . 'MAX(CASE WHEN speed >= ? THEN time END) AS move_end, '
                        . 'MIN(time) AS any_start, '
                        . 'MAX(time) AS any_end',
                        [$minMoveSpeed, $minMoveSpeed]
                    )
                    ->groupBy('h')
                    ->orderBy('h')
                    ->get();
            } catch (\Exception $e) {
                $hours = collect();
            }

            // MotoTrack: km by the same rules as Playback (Tobuli\Services\DeviceDistance), not SUM(positions.distance)
            $kmByDay = \Tobuli\Services\DeviceDistance::instance()->daily($selectedDevice, $utcFrom, $utcTo);

            $byDay = [];
            foreach ($hours as $h) {
                $anyStart = \App\Support\ReportTime::show($h->any_start, 'Y-m-d H:i:s');
                $anyEnd   = \App\Support\ReportTime::show($h->any_end, 'Y-m-d H:i:s');
                $day      = substr($anyStart, 0, 10);

                if (!isset($byDay[$day])) {
                    $byDay[$day] = [
                        'km'        => $kmByDay[$day]['km'] ?? 0,
                        'gap_km'    => $kmByDay[$day]['gap_km'] ?? 0,
                        'start'     => null,
                        'end'       => null,
                        'any_start' => $anyStart,
                        'any_end'   => $anyEnd,
                    ];
                }
                $byDay[$day]['any_start'] = min($byDay[$day]['any_start'], $anyStart);
                $byDay[$day]['any_end']   = max($byDay[$day]['any_end'], $anyEnd);

                if (!empty($h->move_start)) {
                    $mStart = \App\Support\ReportTime::show($h->move_start, 'Y-m-d H:i:s');
                    $mEnd   = \App\Support\ReportTime::show($h->move_end, 'Y-m-d H:i:s');
                    $byDay[$day]['start'] = $byDay[$day]['start'] === null ? $mStart : min($byDay[$day]['start'], $mStart);
                    $byDay[$day]['end']   = $byDay[$day]['end'] === null ? $mEnd : max($byDay[$day]['end'], $mEnd);
                }
            }

            // a day with km but no valid point of its own (same km as the Monthly report and Playback)
            foreach ($kmByDay as $day => $d) {
                if (!isset($byDay[$day]) && $d['km'] > 0) {
                    $byDay[$day] = ['km' => $d['km'], 'gap_km' => $d['gap_km'], 'start' => $day . ' 00:00:00', 'end' => $day . ' 00:00:00', 'any_start' => $day . ' 00:00:00', 'any_end' => $day . ' 00:00:00'];
                }
            }

            ksort($byDay);
            foreach ($byDay as $day => $d) {
                if ($d['km'] <= 0) continue;

                $start = Carbon::parse($d['start'] ?: $d['any_start']);
                $end   = Carbon::parse($d['end'] ?: $d['any_end']);

                $rows[] = [
                    'date'       => Carbon::parse($day),
                    'km'         => round($d['km'], 2),
                    'gap_km'     => round($d['gap_km'], 2),
                    'start_time' => $start,
                    'end_time'   => $end,
                    'duration'   => $end->timestamp - $start->timestamp,
                ];
            }
        }

        $page  = Paginator::resolveCurrentPage();
        $total = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $itemsRows = [];

        foreach ($items as $row) {
            $h = (int) floor($row['duration'] / 3600);
            $m = (int) floor(($row['duration'] % 3600) / 60);
            $s = (int) ($row['duration'] % 60);

            $itemsRows[] = [
                'date'            => $row['date']->format('d M, Y'),
                'date_raw'        => $row['date']->format('Y-m-d'),
                'km'              => $row['km'],
                // part of km driven while the tracker sent nothing (no network / power); included in km
                'gap_km'          => $row['gap_km'] ?? 0,
                'start_time'      => $row['start_time']->format('h:i:s A'),
                'end_time'        => $row['end_time']->format('h:i:s A'),
                'duration'        => $row['duration'],
                'duration_format' => sprintf('%02d:%02d:%02d', $h, $m, $s),
            ];
        }

        $distanceTotals = $selectedDevice ? app(\Tobuli\Services\DeviceDistanceTotals::class)->forDevice($selectedDevice) : null;

        return response()->json([
            'status' => 1,
            'month'  => substr($startDate, 0, 7),
            'months' => [],
            'period' => [
                'start_date' => $startDate,
                'end_date'   => $endDate,
                'start_time' => $startTime,
                'end_time'   => $endTime,
                'days'       => Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1,
            ],
            // km of every active day in the period (not only this page)
            'total_km'        => round(array_sum(array_column($rows, 'km')), 2),
            'generated_at'    => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $itemsRows,
            // today_km: KM travelled today (user time zone)
            // total_km: KM since the GPS was installed (total_since); total_source says where that date came from
            'distance_summary' => $distanceTotals,
        ]);
    }

    /** 'Y-m-d' when the text is a real date, else null. */
    private function dailyYmd($value)
    {
        $value = trim((string) $value);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d') === $value ? $value : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /** 'H:i' when the text is a real clock time, else the default. */
    private function dailyClock($value, $default)
    {
        $value = trim((string) $value);

        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $match)) {
            return $default;
        }

        return sprintf('%02d:%s', (int) $match[1], $match[2]);
    }

    /**
     * Location report: where the vehicles were, point by point (the web "Location Report Details").
     *
     *   device_id           one vehicle (empty / 0 = all vehicles)
     *   search_phrase       vehicle name or plate
     *   date, to_date       Y-m-d, user time zone (to_date defaults to date; from_date also works), at most 31 days
     *   time_range          00:00-23:59 (default), 00:00-06:00, 06:00-12:00, 12:00-18:00 or 18:00-23:59
     *   from_time, to_time  older apps: one time window
     *   limit, page         paging of the points
     *
     * One point per minute for a single day, per 10 minutes up to a week, per hour for longer ranges.
     * Addresses are looked up for the points of the requested page only.
     */
    public function location()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $limit    = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        $today  = \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');
        $date   = $this->reportYmd(request('date')) ?: ($this->reportYmd(request('from_date')) ?: $today);
        $toDate = $this->reportYmd(request('to_date')) ?: $date;

        if ($date > $toDate) {
            list($date, $toDate) = [$toDate, $date];
        }

        $maxDays = 31;
        if (Carbon::parse($date)->diffInDays(Carbon::parse($toDate)) >= $maxDays) {
            $date = Carbon::parse($toDate)->subDays($maxDays - 1)->format('Y-m-d');
        }

        // ---- time of day window ----
        $timeRanges = [
            '00:00-23:59' => '00:00 - 23:59',
            '00:00-06:00' => '00:00 - 06:00',
            '06:00-12:00' => '06:00 - 12:00',
            '12:00-18:00' => '12:00 - 18:00',
            '18:00-23:59' => '18:00 - 23:59',
        ];
        $timeRange = request('time_range');

        if ($timeRange !== null && isset($timeRanges[$timeRange])) {
            list($winFrom, $winTo) = explode('-', $timeRange);
            $operating = $timeRanges[$timeRange];
        } else {
            // older apps: from_time / to_time
            $winFrom = $this->monthlyClock(request('from_time'), '00:00');
            $winTo   = $this->monthlyClock(request('to_time'), '23:59');

            if ($winTo < $winFrom) {
                list($winFrom, $winTo) = [$winTo, $winFrom];
            }

            $operating = $winFrom . ' - ' . $winTo;
        }

        $utcFrom = \App\Support\ReportTime::from($date . ' ' . $winFrom . ':00');
        $utcTo   = \App\Support\ReportTime::from($toDate . ' ' . $winTo . ($winTo === '23:59' ? ':59' : ':00'));

        // one row per minute for a single day, per 10 minutes up to a week, per hour for longer ranges
        $days = Carbon::parse($date)->diffInDays(Carbon::parse($toDate)) + 1;
        if ($days <= 1) {
            $bucketSql = 'DATE_FORMAT(time, "%Y-%m-%d %H:%i:00")';
        } elseif ($days <= 7) {
            $bucketSql = 'CONCAT(DATE_FORMAT(time, "%Y-%m-%d %H:"), LPAD(FLOOR(MINUTE(time) / 10) * 10, 2, "0"), ":00")';
        } else {
            $bucketSql = 'DATE_FORMAT(time, "%Y-%m-%d %H:00:00")';
        }

        $allDevices = $this->user->accessibleDevices()->with('traccar')
            ->get(['id', 'name', 'plate_number', 'traccar_device_id'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $devicesList = $allDevices;

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            })->values();
        }

        $selectedDevice = $deviceId ? $allDevices->firstWhere('id', $deviceId) : null;

        if ($deviceId) {
            $devicesList = $devicesList->where('id', $deviceId)->values();
        }

        $winFromMin = (int) substr($winFrom, 0, 2) * 60 + (int) substr($winFrom, 3, 2);
        $winToMin   = (int) substr($winTo, 0, 2) * 60 + (int) substr($winTo, 3, 2);

        $rows    = [];
        $summary = ['vehicles' => $devicesList->count(), 'distance' => 0, 'speed_sum' => 0, 'speed_n' => 0, 'max_speed' => 0];

        // MotoTrack: the stored km hours of every listed vehicle in one query (Tobuli\Services\DeviceDistance)
        \Tobuli\Services\DeviceDistance::instance()->preload($devicesList->pluck('id')->all(), $utcFrom, $utcTo);

        foreach ($devicesList as $device) {
            if (!$device->traccar)
                continue;

            try {
                $groups = \App\Support\ReportTime::dailyWindow($device->positions(), $winFrom, $winTo)
                    ->where('valid', '>', 0)
                    ->where('time', '>=', $utcFrom)
                    ->where('time', '<=', $utcTo)
                    ->selectRaw($bucketSql . ' AS b,
                        MIN(time) AS t_start, MAX(time) AS t_end,
                        SUBSTRING_INDEX(GROUP_CONCAT(latitude ORDER BY time), ",", 1) AS lat,
                        SUBSTRING_INDEX(GROUP_CONCAT(longitude ORDER BY time), ",", 1) AS lng,
                        SUBSTRING_INDEX(GROUP_CONCAT(speed ORDER BY time), ",", 1) AS first_speed,
                        MAX(speed) AS mx,
                        SUM(CASE WHEN speed > 0 THEN speed ELSE 0 END) AS moving_sum,
                        SUM(CASE WHEN speed > 0 THEN 1 ELSE 0 END) AS moving_n')
                    ->groupBy('b')
                    ->orderBy('b')
                    ->get();
            } catch (\Exception $e) {
                $groups = collect();
            }

            // MotoTrack: km by the same rules as Playback (Tobuli\Services\DeviceDistance), inside the time window of each day
            $summary['distance'] += \Tobuli\Services\DeviceDistance::instance()->windowKm($device, $date, $toDate, $winFrom, $winTo);

            foreach ($groups as $g) {
                $localStart = \App\Support\ReportTime::show($g->t_start, 'Y-m-d H:i:s');
                $localEnd   = \App\Support\ReportTime::show($g->t_end, 'Y-m-d H:i:s');

                $minuteOfDay = (int) substr($localStart, 11, 2) * 60 + (int) substr($localStart, 14, 2);
                if ($minuteOfDay < $winFromMin || $minuteOfDay > $winToMin) continue;

                $summary['speed_sum'] += (float) $g->moving_sum;
                $summary['speed_n']   += (int) $g->moving_n;
                $summary['max_speed']  = max($summary['max_speed'], (float) $g->mx);

                $rows[] = [
                    'vehicle' => $device->name,
                    'plate'   => $device->plate_number,
                    'date'    => substr($localStart, 0, 10),
                    'start'   => substr($localStart, 11, 8),
                    'end'     => substr($localEnd, 11, 8),
                    'sort'    => $localStart,
                    'lat'     => $g->lat !== null ? (float) $g->lat : null,
                    'lng'     => $g->lng !== null ? (float) $g->lng : null,
                    'speed'   => round((float) $g->first_speed, 2),
                ];
            }
        }

        usort($rows, function ($x, $y) {
            return [$x['sort'], $x['vehicle']] <=> [$y['sort'], $y['vehicle']];
        });

        $distance = round($summary['distance'], 2);
        $avgSpeed = $summary['speed_n'] ? round($summary['speed_sum'] / $summary['speed_n'], 2) : 0;
        $maxSpeed = round($summary['max_speed'], 2);

        $page  = Paginator::resolveCurrentPage();
        $items = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $limit, $limit), count($rows), $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        // addresses for the points of this page only (cached 30 days, like the web report)
        $itemsRows = [];

        foreach ($items as $row) {
            $nearBy = '-';

            if ($row['lat'] !== null && $row['lng'] !== null) {
                try {
                    $address = $this->tripAddress($row['lat'], $row['lng']);
                    $nearBy  = $address ?: '-';
                } catch (\Exception $e) {
                    $nearBy = '-';
                }
            }

            $itemsRows[] = [
                'vehicle'      => $row['vehicle'] . ($row['plate'] ? ' (' . $row['plate'] . ')' : ''),
                'vehicle_name' => $row['vehicle'],
                'date'         => $row['date'],
                'start_time'   => $row['start'],
                'end_time'     => $row['end'],
                'clock_time'   => $row['start'],   // kept for older apps
                'device_time'  => $row['start'],   // kept for older apps
                'latitude'     => $row['lat'] !== null ? round($row['lat'], 6) : null,
                'longitude'    => $row['lng'] !== null ? round($row['lng'], 6) : null,
                'nearby'       => $nearBy,
                'speed'        => $row['speed'],
                'map_url'      => $row['lat'] !== null ? 'https://maps.google.com/?q=' . $row['lat'] . ',' . $row['lng'] : null,
            ];
        }

        return response()->json([
            'status'    => 1,
            'date'      => $date,
            'to_date'   => $toDate,
            'from_time' => $winFrom,
            'to_time'   => $winTo,
            'devices_list'    => $this->formatDevicesList($allDevices),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $itemsRows,
            // over the whole range (all pages), like the summary boxes of the web report
            'summary'         => [
                'vehicles'  => $summary['vehicles'],
                'distance'  => $distance,
                'avg_speed' => $avgSpeed,
                'operating' => $operating,
                'max_speed' => $maxSpeed,
            ],
            'generated_at'    => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
        ]);
    }

    public function objects()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);

        // ---- same calculation as the web engine report: dates in the user's time zone ----
        // "date" (from) as before, plus the optional "to_date" and "time_range" the web report has.
        $today  = \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');
        $date   = $this->reportYmd(request('date')) ?: $today;
        $toDate = $this->reportYmd(request('to_date')) ?: $date;

        if ($date > $toDate) {
            list($date, $toDate) = [$toDate, $date];
        }

        $maxDays = 62;
        if (Carbon::parse($date)->diffInDays(Carbon::parse($toDate)) >= $maxDays) {
            $date = Carbon::parse($toDate)->subDays($maxDays - 1)->format('Y-m-d');
        }

        $timeRanges = [
            '00:00-23:59' => '00:00 - 23:59',
            '00:00-06:00' => '00:00 - 06:00',
            '06:00-12:00' => '06:00 - 12:00',
            '12:00-18:00' => '12:00 - 18:00',
            '18:00-23:59' => '18:00 - 23:59',
        ];
        $timeRange = request('time_range', '00:00-23:59');
        if (!isset($timeRanges[$timeRange])) $timeRange = '00:00-23:59';
        list($winFrom, $winTo) = explode('-', $timeRange);

        $allDevices = $this->user->accessibleDevices()
            ->get(['id', 'name', 'plate_number', 'traccar_device_id'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $devicesList = $allDevices;

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            })->values();
        }

        $dropdownList   = $devicesList;
        $selectedDevice = $deviceId ? $allDevices->firstWhere('id', $deviceId) : null;

        if ($deviceId) {
            $devicesList = $devicesList->where('id', $deviceId)->values();
        }

        // one window per day, as UTC timestamps; never past "now"
        $nowTs   = time();
        $windows = [];
        for ($d = Carbon::parse($date); $d->format('Y-m-d') <= $toDate; $d->addDay()) {
            $day   = $d->format('Y-m-d');
            $start = strtotime(\App\Support\ReportTime::from($day . ' ' . $winFrom . ':00'));
            $end   = strtotime(\App\Support\ReportTime::from($day . ' ' . $winTo . ($winTo === '23:59' ? ':59' : ':00')));
            $end   = min($end, $nowTs);
            if ($end > $start) {
                $windows[] = [$start, $end];
            }
        }

        $threshold = 300;   // a gap longer than 5 min counts as engine off

        // same cache key / format as the web report, so both share the computed segments
        $cacheKey = $this->reportRowsCacheKey('engine', $devicesList, [
            $date, $toDate, $timeRange, $threshold,
            $devicesList->map(function ($device) { return [$device->name, $device->plate_number]; })->values()->all(),
        ]);
        $cached = $this->reportRemember($cacheKey, 60, function () use ($devicesList, $windows, $threshold) {
            $segments  = [];
            $totals    = ['off' => 0, 'on' => 0, 'idle' => 0];

            foreach ($devicesList as $device) {
                if (!$device->traccar || empty($windows))
                    continue;

                $vehicleName = $device->name . ($device->plate_number ? ' (' . $device->plate_number . ')' : '');

                try {
                    $points = [];
                    $rows = $device->positions()
                        ->where('valid', '>', 0)
                        ->where('time', '>=', date('Y-m-d H:i:s', $windows[0][0]))
                        ->where('time', '<=', date('Y-m-d H:i:s', end($windows)[1]))
                        ->orderBy('time')
                        ->select(['time', 'speed'])
                        ->cursor();

                    foreach ($rows as $pos) {
                        $points[] = [strtotime((string) $pos->getAttributes()['time']), (float) $pos->speed];
                    }
                } catch (\Exception $e) {
                    $points = [];
                }

                $idx = 0;
                $n   = count($points);

                foreach ($windows as $w) {
                    list($wStart, $wEnd) = $w;
                    $raw = [];   // [status, fromTs, toTs]

                    while ($idx < $n && $points[$idx][0] < $wStart) $idx++;

                    $inWin = [];
                    $j = $idx;
                    while ($j < $n && $points[$j][0] <= $wEnd) { $inWin[] = $points[$j]; $j++; }

                    if (empty($inWin)) {
                        $raw[] = ['Off', $wStart, $wEnd];
                    } else {
                        if ($inWin[0][0] > $wStart) $raw[] = ['Off', $wStart, $inWin[0][0]];

                        for ($k = 1; $k < count($inWin); $k++) {
                            $prev = $inWin[$k - 1];
                            $cur  = $inWin[$k];
                            $gap  = $cur[0] - $prev[0];

                            if ($gap > $threshold) {
                                $raw[] = ['Off', $prev[0], $cur[0]];
                            } else {
                                $raw[] = [$prev[1] > 0 ? 'On' : 'Idle', $prev[0], $cur[0]];
                            }
                        }

                        $lastTs = $inWin[count($inWin) - 1][0];
                        if ($wEnd > $lastTs) $raw[] = ['Off', $lastTs, $wEnd];
                    }

                    // merge consecutive pieces with the same status into one row
                    $merged = [];
                    foreach ($raw as $r) {
                        $last = count($merged) - 1;
                        if ($last >= 0 && $merged[$last][0] === $r[0] && $merged[$last][2] === $r[1]) {
                            $merged[$last][2] = $r[2];
                        } else {
                            $merged[] = $r;
                        }
                    }

                    foreach ($merged as $m) {
                        $duration = max(0, $m[2] - $m[1]);
                        $totals[strtolower($m[0])] += $duration;

                        if ($duration <= 60) continue;   // hide very short pieces

                        $segments[] = [
                            'vehicle'  => $vehicleName,
                            'status'   => $m[0],
                            'from'     => \App\Support\ReportTime::show(date('Y-m-d H:i:s', $m[1]), 'Y-m-d H:i:s'),
                            'to'       => \App\Support\ReportTime::show(date('Y-m-d H:i:s', $m[2]), 'Y-m-d H:i:s'),
                            'duration' => $duration,
                        ];
                    }
                }
            }
            return ['segments' => $segments, 'totals' => $totals];
        });
        $segments = $cached['segments'];
        $totals   = $cached['totals'];

        $statusFilter = strtolower(trim(request()->input('status', '')));
        if ($statusFilter && in_array($statusFilter, ['on', 'off', 'idle'])) {
            $segments = array_values(array_filter($segments, function ($s) use ($statusFilter) {
                return strtolower($s['status']) === $statusFilter;
            }));
        }

        $limit = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $page   = Paginator::resolveCurrentPage();
        $total  = count($segments);
        $sliced = array_slice($segments, ($page - 1) * $limit, $limit);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $itemsRows = $items->getCollection()->map(function ($seg) {
            return [
                'vehicle'  => $seg['vehicle'],
                'status'   => $seg['status'],
                'from'     => Carbon::parse($seg['from'])->format('d M Y h:i:s A'),
                'to'       => Carbon::parse($seg['to'])->format('d M Y h:i:s A'),
                'duration' => $this->reportHms((int) $seg['duration']),
            ];
        })->values()->all();

        foreach ($totals as &$t) {
            $t = $this->reportHms((int) $t);
        }
        unset($t);

        return response()->json([
            'status'         => 1,
            'date'           => $date,
            'to_date'        => $toDate,
            'totals'         => $totals,
            'events'         => $total,
            'generated_at'   => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
            'devices_list'   => $this->formatDevicesList($dropdownList),
            'selected_device'=> $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'     => $this->paginationMeta($items),
            'items'          => $itemsRows,
        ]);
    }

    /**
     * Speed report: max / average / min speed of the vehicles by minute (the web "Speed Report Details").
     *
     *   device_id           one vehicle (empty / 0 = all vehicles)
     *   search_phrase       vehicle name or plate
     *   date, to_date       Y-m-d, user time zone (to_date defaults to date; from_date also works), at most 31 days
     *   time_range          00:00-23:59 (default), 00:00-06:00, 06:00-12:00, 12:00-18:00 or 18:00-23:59
     *   from_time, to_time  older apps: one time window
     *   limit, page         paging of the rows
     *
     * One row per minute for a single day, per 10 minutes up to a week, per hour for longer ranges.
     * `chart` has one line per vehicle (its max speed); for a single vehicle it has max, avg and min.
     */
    public function speed()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $limit    = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        $today  = \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');
        $date   = $this->reportYmd(request('date')) ?: ($this->reportYmd(request('from_date')) ?: $today);
        $toDate = $this->reportYmd(request('to_date')) ?: $date;

        if ($date > $toDate) {
            list($date, $toDate) = [$toDate, $date];
        }

        $maxDays = 31;
        if (Carbon::parse($date)->diffInDays(Carbon::parse($toDate)) >= $maxDays) {
            $date = Carbon::parse($toDate)->subDays($maxDays - 1)->format('Y-m-d');
        }

        // ---- time of day window ----
        $timeRanges = [
            '00:00-23:59' => '00:00 - 23:59',
            '00:00-06:00' => '00:00 - 06:00',
            '06:00-12:00' => '06:00 - 12:00',
            '12:00-18:00' => '12:00 - 18:00',
            '18:00-23:59' => '18:00 - 23:59',
        ];
        $timeRange = request('time_range');

        if ($timeRange !== null && isset($timeRanges[$timeRange])) {
            list($winFrom, $winTo) = explode('-', $timeRange);
        } else {
            // older apps: from_time / to_time
            $winFrom = $this->monthlyClock(request('from_time'), '00:00');
            $winTo   = $this->monthlyClock(request('to_time'), '23:59');

            if ($winTo < $winFrom) {
                list($winFrom, $winTo) = [$winTo, $winFrom];
            }
        }

        $utcFrom = \App\Support\ReportTime::from($date . ' ' . $winFrom . ':00');
        $utcTo   = \App\Support\ReportTime::from($toDate . ' ' . $winTo . ($winTo === '23:59' ? ':59' : ':00'));

        // grouping: 1 minute for one day, 10 minutes up to a week, 1 hour for longer ranges
        $days = Carbon::parse($date)->diffInDays(Carbon::parse($toDate)) + 1;
        if ($days <= 1) {
            $bucketSql   = 'DATE_FORMAT(time, "%Y-%m-%d %H:%i:00")';
            $bucketLabel = '1 minute';
        } elseif ($days <= 7) {
            $bucketSql   = 'CONCAT(DATE_FORMAT(time, "%Y-%m-%d %H:"), LPAD(FLOOR(MINUTE(time) / 10) * 10, 2, "0"), ":00")';
            $bucketLabel = '10 minutes';
        } else {
            $bucketSql   = 'DATE_FORMAT(time, "%Y-%m-%d %H:00:00")';
            $bucketLabel = '1 hour';
        }

        $allDevices = $this->user->accessibleDevices()->with('traccar')
            ->get(['id', 'name', 'plate_number', 'traccar_device_id'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $devicesList = $allDevices;

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            })->values();
        }

        $selectedDevice = $deviceId ? $allDevices->firstWhere('id', $deviceId) : null;

        if ($deviceId) {
            $devicesList = $devicesList->where('id', $deviceId)->values();
        }

        $rows       = [];
        $series     = [];   // vehicle name => [local bucket label => max speed]
        $winFromMin = (int) substr($winFrom, 0, 2) * 60 + (int) substr($winFrom, 3, 2);
        $winToMin   = (int) substr($winTo, 0, 2) * 60 + (int) substr($winTo, 3, 2);

        foreach ($devicesList as $device) {
            if (!$device->traccar)
                continue;

            try {
                $groups = \App\Support\ReportTime::dailyWindow($device->positions(), $winFrom, $winTo)
                    ->where('valid', '>', 0)
                    ->where('time', '>=', $utcFrom)
                    ->where('time', '<=', $utcTo)
                    ->selectRaw($bucketSql . ' AS b,
                        MAX(speed) AS mx, AVG(speed) AS av, MIN(speed) AS mn, COUNT(*) AS cnt,
                        MIN(time) AS t_start, MAX(time) AS t_end,
                        SUBSTRING_INDEX(GROUP_CONCAT(latitude ORDER BY time DESC), ",", 1) AS lat,
                        SUBSTRING_INDEX(GROUP_CONCAT(longitude ORDER BY time DESC), ",", 1) AS lng')
                    ->groupBy('b')
                    ->orderBy('b')
                    ->get();
            } catch (\Exception $e) {
                $groups = collect();
            }

            foreach ($groups as $g) {
                $localStart = \App\Support\ReportTime::show($g->t_start, 'Y-m-d H:i:s');
                $localEnd   = \App\Support\ReportTime::show($g->t_end, 'Y-m-d H:i:s');
                $bucket     = \App\Support\ReportTime::show($g->b, 'Y-m-d H:i');

                // keep only buckets inside the daily time window
                $minuteOfDay = (int) substr($localStart, 11, 2) * 60 + (int) substr($localStart, 14, 2);
                if ($minuteOfDay < $winFromMin || $minuteOfDay > $winToMin) continue;

                $mx = round((float) $g->mx, 2);
                $av = round((float) $g->av, 2);
                $mn = round((float) $g->mn, 2);

                $series[$device->name][$bucket] = $mx;

                $rows[] = [
                    'vehicle' => $device->name,
                    'date'    => substr($localStart, 0, 10),
                    'start'   => substr($localStart, 11, 8),
                    'end'     => substr($localEnd, 11, 8),
                    'sort'    => $localStart,
                    'bucket'  => $bucket,
                    'lat'     => $g->lat !== null ? (float) $g->lat : null,
                    'lng'     => $g->lng !== null ? (float) $g->lng : null,
                    'max'     => $mx,
                    'avg'     => $av,
                    'min'     => $mn,
                    'cnt'     => (int) $g->cnt,
                ];
            }
        }

        usort($rows, function ($x, $y) {
            return [$x['sort'], $x['vehicle']] <=> [$y['sort'], $y['vehicle']];
        });

        // overall min / max / average over every row of the report (not just the current page);
        // the average is weighted by the number of positions in each bucket
        $speedSummary = null;
        if ($rows) {
            $positionCount = array_sum(array_column($rows, 'cnt'));
            $weighted      = 0;
            foreach ($rows as $r) $weighted += $r['avg'] * $r['cnt'];

            $speedSummary = [
                'max_speed' => max(array_column($rows, 'max')),
                'min_speed' => min(array_column($rows, 'min')),
                'avg_speed' => $positionCount ? round($weighted / $positionCount, 2) : 0,
            ];
        }

        // chart: one line per vehicle (max speed); a single vehicle shows max / avg / min
        $labels = array_values(array_unique(array_column($rows, 'bucket')));
        sort($labels);

        $multiDay  = $date !== $toDate;
        $chartData = [
            'labels'   => array_map(function ($l) use ($multiDay) { return $multiDay ? substr($l, 5, 11) : substr($l, 11, 5); }, $labels),
            'datasets' => [],
            // older apps read these for one vehicle
            'max' => [], 'avg' => [], 'min' => [],
        ];

        if ($selectedDevice) {
            $byBucket = [];
            foreach ($rows as $r) $byBucket[$r['bucket']] = $r;
            foreach (['max' => 'Maximum', 'avg' => 'Average', 'min' => 'Minimum'] as $key => $title) {
                $chartData['datasets'][] = [
                    'label' => $title,
                    'data'  => array_map(function ($l) use ($byBucket, $key) { return isset($byBucket[$l]) ? $byBucket[$l][$key] : null; }, $labels),
                ];
                $chartData[$key] = end($chartData['datasets'])['data'];
            }
        } else {
            foreach ($series as $name => $points) {
                $chartData['datasets'][] = [
                    'label' => $name,
                    'data'  => array_map(function ($l) use ($points) { return $points[$l] ?? null; }, $labels),
                ];
            }
        }

        $page   = Paginator::resolveCurrentPage();
        $total  = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $itemsRows = [];

        foreach ($items as $row) {
            $itemsRows[] = [
                'vehicle'    => $row['vehicle'],
                'date'       => $row['date'],
                'start_time' => $row['start'],
                'end_time'   => $row['end'],
                'time'       => substr($row['start'], 0, 5),   // kept for older apps
                'latitude'   => $row['lat'] !== null ? round($row['lat'], 6) : null,
                'longitude'  => $row['lng'] !== null ? round($row['lng'], 6) : null,
                'max_speed'  => $row['max'],
                'avg_speed'  => $row['avg'],
                'min_speed'  => $row['min'],
                'map_url'    => $row['lat'] !== null ? 'https://maps.google.com/?q=' . $row['lat'] . ',' . $row['lng'] : null,
            ];
        }

        return response()->json([
            'status'          => 1,
            'date'            => $date,
            'to_date'         => $toDate,
            'from_time'       => $winFrom,
            'to_time'         => $winTo,
            'bucket_label'    => $bucketLabel,
            'devices_list'    => $this->formatDevicesList($allDevices),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'chart'           => $chartData,
            'items'           => $itemsRows,
            // overall km/h over the whole range (null when there is no data)
            'speed_summary'   => $speedSummary,
            'generated_at'    => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
        ]);
    }

    public function trip()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = request('device_id');

        // ---- same range / time zone rules as the web trip report ----
        // Range: from_day/from_month/from_year + from_time to to_day/to_month/to_year + to_time (max 31 days).
        // The old single "date" parameter still works (that whole day).
        // When the server clock/database already run in local time (e.g. Asia/Dhaka) the stored position
        // times are local too, so the user offset must not be added a second time.
        $tripLocal = date_default_timezone_get() !== 'UTC';
        $today     = $tripLocal ? date('Y-m-d') : \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');
        $oldDate   = $this->reportYmd(request('date'));
        $defDay    = Carbon::parse($oldDate ?: $today)->startOfDay();

        $fromDay  = $this->tripDateParts('from', $defDay);
        $toDay    = $this->tripDateParts('to', $defDay);
        $fromTime = $this->tripTime('from_time', '00:00');
        $toTime   = $this->tripTime('to_time', '23:59');

        if ($fromDay->gt($toDay)) {
            list($fromDay, $toDay) = [$toDay, $fromDay];
        }

        $maxDays = 31;
        if ($fromDay->diffInDays($toDay) >= $maxDays) {
            $fromDay = $toDay->copy()->subDays($maxDays - 1);
        }

        $utcFrom = $fromDay->format('Y-m-d') . ' ' . $fromTime . ':00';
        $utcTo   = $toDay->format('Y-m-d') . ' ' . $toTime . ':59';
        if (!$tripLocal) {
            $utcFrom = \App\Support\ReportTime::from($utcFrom);
            $utcTo   = \App\Support\ReportTime::from($utcTo);
        }

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'traccar_device_id'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            })->values();
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $rows = [];

        if ($selectedDevice && $selectedDevice->traccar) {
            // same cache key as the web report, so both share the computed trips
            $cacheKey = 'distance-report:trip:v2:' . $this->user->id . ':' . $selectedDevice->id . ':'
                . sha1(json_encode([$selectedDevice->traccar_device_id, $utcFrom, $utcTo, date_default_timezone_get()]));

            $rows = $this->reportRemember($cacheKey, 60, function () use ($selectedDevice, $utcFrom, $utcTo) {
                // the same points as the web trip report and the Playback page (every point with coordinates)
                $positions = $selectedDevice->positions()
                    ->where('time', '>=', $utcFrom)
                    ->where('time', '<=', $utcTo)
                    ->orderBy('time')
                    ->get(['time', 'speed', 'latitude', 'longitude']);

                // addresses are looked up later, only for the trips on the requested page
                return $positions->count() > 0
                    ? $this->buildTrips($positions, false) : [];
            });
        }

        // summary (all trips in the range)
        $totalSeconds = 0;
        foreach ($rows as $r) {
            list($h, $m, $sec) = array_map('intval', explode(':', $r['duration']));
            $totalSeconds += $h * 3600 + $m * 60 + $sec;
        }
        $totalKm = round(array_sum(array_column($rows, 'distance')), 2);
        $summary = [
            'trips'     => count($rows),
            'distance'  => $totalKm,
            'duration'  => sprintf('%02d:%02d:%02d', intdiv($totalSeconds, 3600), intdiv($totalSeconds % 3600, 60), $totalSeconds % 60),
            'avg_speed' => $totalSeconds > 0 ? round(array_sum(array_column($rows, 'drive_distance')) / ($totalSeconds / 3600), 2) : 0,
        ];

        $limit = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $page   = Paginator::resolveCurrentPage();
        $total  = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

        foreach ($sliced as &$sRow) {
            $sRow['from'] = $this->tripAddress($sRow['from_lat'], $sRow['from_lng']);
            $sRow['to']   = $this->tripAddress($sRow['to_lat'], $sRow['to_lng']);
            // times in the user's time zone (already local when the server runs in local time)
            if (!$tripLocal) {
                $sRow['start_time'] = \App\Support\ReportTime::show($sRow['start_time'], 'Y-m-d H:i:s');
                $sRow['end_time']   = \App\Support\ReportTime::show($sRow['end_time'], 'Y-m-d H:i:s');
            }
        }
        unset($sRow);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $itemsRows = $items->getCollection()->map(function ($row) {
            return [
                'start_time' => $row['start_time'],
                'end_time'   => $row['end_time'],
                'duration'   => $row['duration'],
                'distance'   => $row['distance'],
                'speed'      => $row['speed'],
                'from'       => $row['from'],
                'to'         => $row['to'],
                'from_lat'   => $row['from_lat'],
                'from_lng'   => $row['from_lng'],
                'to_lat'     => $row['to_lat'],
                'to_lng'     => $row['to_lng'],
            ];
        })->values()->all();

        return response()->json([
            'status'          => 1,
            'date'            => $fromDay->format('Y-m-d'),
            'from_date'       => $fromDay->format('Y-m-d'),
            'to_date'         => $toDay->format('Y-m-d'),
            'from_time'       => $fromTime,
            'to_time'         => $toTime,
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'summary'         => $summary,
            'generated_at'    => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
            'pagination'      => $this->paginationMeta($items),
            'items'           => $itemsRows,
        ]);
    }

    private function reportYmd($value)
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value))
            return null;

        list($y, $m, $d) = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y) ? $value : null;
    }

    private function tripDateParts(string $prefix, Carbon $default): Carbon
    {
        $day   = (int) request($prefix . '_day', 0);
        $month = (int) request($prefix . '_month', 0);
        $year  = (int) request($prefix . '_year', 0);

        if (!$day || !$month || !$year || $year < 2000 || $year > 2100 || $month > 12)
            return $default->copy()->startOfDay();

        $day = min($day, Carbon::create($year, $month, 1)->daysInMonth);

        return Carbon::create($year, $month, $day)->startOfDay();
    }

    private function tripTime(string $key, string $default): string
    {
        $value = (string) request($key, $default);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $default;
    }

    /** Redis cache with a plain fallback (same behaviour as the web report). */
    private function reportRemember($key, $seconds, callable $compute)
    {
        $cache = null;
        try {
            $cache = \Illuminate\Support\Facades\Cache::store('redis');
            $value = $cache->get($key);
            if ($value !== null) return $value;
        } catch (\Exception $e) {
            $cache = null;
        }

        $value = $compute();

        if ($cache && $value !== null) {
            try {
                $cache->put($key, $value, Carbon::now()->addSeconds($seconds));
            } catch (\Exception $e) {}
        }

        return $value;
    }

    /** Address of a point, cached for 30 days (same key as the web report). */
    private function tripAddress($lat, $lng)
    {
        $key = 'distance-report:address:v1:' . sha1(json_encode([
            \Language::iso(), settings('main_settings.geocoders.primary'), round($lat, 6), round($lng, 6),
        ]));

        return $this->reportRemember($key, 30 * 24 * 60 * 60, function () use ($lat, $lng) {
            $address = $this->resolveAddress($lat, $lng);
            return $address === '-' ? null : $address;
        }) ?? '-';
    }

    private function reportRowsCacheKey($report, $devices, array $filters)
    {
        return 'distance-report:' . $report . ':rows:v1:' . $this->user->id . ':' . sha1(json_encode([
            $devices->map(function ($device) {
                return [$device->id, $device->traccar_device_id];
            })->values()->all(),
            $filters, \Language::iso(), date_default_timezone_get(),
            $this->user->timezone,
        ]));
    }

    private function reportXmlNumber(string $xml, string $tag): float
    {
        return preg_match('/<' . preg_quote($tag, '/') . '>\s*([-\d.]+)\s*</i', $xml, $m) ? (float) $m[1] : 0.0;
    }

    private function reportHms(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * Same trip rules as the web trip report (Frontend\DistanceReportController::buildTrips), so the app and the portal
     * show the same trips for the same vehicle and range:
     *   - every point with coordinates is used (like the Playback page)
     *   - a step is "drive" when either end is faster than 3 km/h
     *   - a gap of more than 5 minutes is a "gap" step when the vehicle moved 200 m or more, otherwise a stop
     *   - duration is driving time only, distance is driving distance + gap distance
     */
    private function buildTrips($positions, $resolveAddresses = true)
    {
        $moveSpeed = 3;
        $gapSec    = 300;
        $gapMoveKm = 0.2;

        $points = [];
        foreach ($positions as $pos) {
            if ($pos->latitude === null || $pos->longitude === null || ((float) $pos->latitude == 0 && (float) $pos->longitude == 0)) {
                continue;
            }
            $points[] = $pos;
        }

        $rows = [];
        $trip = null;
        $maxKmh = \Tobuli\Services\TrackDistance::MAX_KMH;

        // Filter out isolated out-and-back teleports (fast spikes or parked/stale jumps >= 1 km that snap back)
        $cleanPoints = [];
        $totalPts = count($points);
        for ($idx = 0; $idx < $totalPts; $idx++) {
            $cur = $points[$idx];
            if ($idx > 0 && $idx + 1 < $totalPts && count($cleanPoints) > 0) {
                $prevPt = $cleanPoints[count($cleanPoints) - 1];
                $nextPt = $points[$idx + 1];
                $ab = $this->haversine($prevPt->latitude, $prevPt->longitude, $cur->latitude, $cur->longitude);
                $bc = $this->haversine($cur->latitude, $cur->longitude, $nextPt->latitude, $nextPt->longitude);
                $ac = $this->haversine($prevPt->latitude, $prevPt->longitude, $nextPt->latitude, $nextPt->longitude);
                $dtTotal = strtotime($nextPt->time) - strtotime($prevPt->time);
                $dtBc    = max(1, strtotime($nextPt->time) - strtotime($cur->time));
                $bcKmh   = $bc / ($dtBc / 3600);
                if ($ab >= 1.0 && $bc >= 1.0 && ($ac <= 0.3 || $ac < ($ab + $bc) * 0.05) && (round((float) $cur->speed) <= $moveSpeed || $bcKmh > $maxKmh) && $dtTotal <= 7200) {
                    continue;
                }
            }
            $cleanPoints[] = $cur;
        }
        $points = $cleanPoints;

        for ($i = 1; $i < count($points); $i++) {
            $a  = $points[$i - 1];
            $b  = $points[$i];
            $dt = strtotime($b->time) - strtotime($a->time);
            $km = $this->haversine($a->latitude, $a->longitude, $b->latitude, $b->longitude);
            if ($dt > 0 && $km / ($dt / 3600) > $maxKmh) {
                $km = 0;
            }

            if ($dt > $gapSec) {
                $fakeGap = false;
                if ($km >= $gapMoveKm) {
                    $aOdo = (!empty($a->other) && preg_match('/<odometer>\s*([0-9.]+)\s*</i', (string) $a->other, $ma)) ? ((float) $ma[1] / 1000) : null;
                    $bOdo = (!empty($b->other) && preg_match('/<odometer>\s*([0-9.]+)\s*</i', (string) $b->other, $mb)) ? ((float) $mb[1] / 1000) : null;
                    if ($aOdo !== null && $bOdo !== null && $aOdo > 1.0 && $bOdo > 1.0) {
                        $odoDiff = $bOdo - $aOdo;
                        if ($odoDiff <= 0.0 || ($dt > 0 && $odoDiff / ($dt / 3600) > $maxKmh)) {
                            $fakeGap = true;
                        }
                    }
                }
                $type = (!$fakeGap && $km >= $gapMoveKm) ? 'gap' : 'stop';
            } elseif (round((float) $a->speed) > $moveSpeed || round((float) $b->speed) > $moveSpeed) {
                $type = 'drive';
            } else {
                $type = 'stop';
            }

            if ($type === 'stop') {
                if ($trip) {
                    $rows[] = $this->tripRow($trip, $resolveAddresses);
                    $trip = null;
                }
                continue;
            }

            if (! $trip) {
                $trip = ['first' => $a, 'last' => $b, 'drive_sec' => 0, 'drive_km' => 0, 'gap_km' => 0, 'speed_sum' => 0, 'speed_n' => 0];
            }

            $trip['last'] = $b;

            if ($type === 'drive') {
                $trip['drive_sec'] += $dt;
                $trip['drive_km']  += $km;
                $trip['speed_sum'] += (float) $b->speed;
                $trip['speed_n']++;
            } else {
                $trip['gap_km'] += $km;
            }
        }

        if ($trip) {
            $rows[] = $this->tripRow($trip, $resolveAddresses);
        }

        return $rows;
    }

    private function tripRow(array $trip, $resolveAddresses = true)
    {
        $first = $trip['first'];
        $last  = $trip['last'];
        $duration = (int) $trip['drive_sec'];

        return [
            'start_time'     => Carbon::parse($first->time)->format('Y-m-d H:i:s'),
            'end_time'       => Carbon::parse($last->time)->format('Y-m-d H:i:s'),
            'duration'       => sprintf('%02d:%02d:%02d', intdiv($duration, 3600), intdiv($duration % 3600, 60), $duration % 60),
            'distance'       => round($trip['drive_km'] + $trip['gap_km'], 2),
            'drive_distance' => round($trip['drive_km'], 2),
            'gap_distance'   => round($trip['gap_km'], 2),
            'speed'          => $trip['speed_n'] > 0 ? round($trip['speed_sum'] / $trip['speed_n'], 2) : 0,
            'from'           => $resolveAddresses ? $this->resolveAddress($first->latitude, $first->longitude) : '-',
            'to'             => $resolveAddresses ? $this->resolveAddress($last->latitude, $last->longitude) : '-',
            'from_lat'       => $first->latitude,
            'from_lng'       => $first->longitude,
            'to_lat'         => $last->latitude,
            'to_lng'         => $last->longitude,
        ];
    }

    private function finalizeTrip($tripStart, $positions, $resolveAddresses = true)
    {
        if (count($positions) < 2) return null;

        $tripEnd = Carbon::parse($positions[count($positions) - 1]->time);
        $duration = $tripEnd->timestamp - $tripStart->timestamp;

        if ($duration < 60) return null;

        $distKm = 0;
        $totalSpeed = 0;
        $speedCount = 0;

        for ($i = 1; $i < count($positions); $i++) {
            $distKm += $this->haversine(
                $positions[$i - 1]->latitude, $positions[$i - 1]->longitude,
                $positions[$i]->latitude, $positions[$i]->longitude
            );
            $sp = (float) $positions[$i]->speed;
            $totalSpeed += $sp;
            $speedCount++;
        }

        $avgSpeed = $speedCount > 0 ? round($totalSpeed / $speedCount, 2) : 0;
        $first  = $positions[0];
        $last   = $positions[count($positions) - 1];
        $fromLoc = $resolveAddresses ? $this->resolveAddress($first->latitude, $first->longitude) : '-';
        $toLoc   = $resolveAddresses ? $this->resolveAddress($last->latitude, $last->longitude) : '-';

        $h = (int) floor($duration / 3600);
        $m = (int) floor(($duration % 3600) / 60);
        $s = (int) ($duration % 60);

        return [
            'start_time' => $tripStart->format('Y-m-d H:i:s'),
            'end_time'   => $tripEnd->format('Y-m-d H:i:s'),
            'duration'   => sprintf('%02d:%02d:%02d', $h, $m, $s),
            'distance'   => round($distKm, 2),
            'speed'      => $avgSpeed,
            'from'       => $fromLoc,
            'to'         => $toLoc,
            'from_lat'   => $first->latitude,
            'from_lng'   => $first->longitude,
            'to_lat'     => $last->latitude,
            'to_lng'     => $last->longitude,
        ];
    }

    private function haversine($lat1, $lon1, $lat2, $lon2)
    {
        $r = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);
        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function resolveAddress($lat, $lng)
    {
        try {
            $geo = GeoLocation::byCoordinates($lat, $lng);
            if ($geo) {
                $arr = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                return isset($arr['address']) && $arr['address'] ? $arr['address'] : '-';
            }
        } catch (\Exception $e) {}
        return '-';
    }

    /**
     * @param $devices
     * @return array
     */
    protected function formatDevicesList($devices)
    {
        return $devices->map(function ($device) {
            return [
                'id'           => (int)$device->id,
                'name'         => $device->name,
                'plate_number' => $device->plate_number,
            ];
        })->values()->all();
    }

    /**
     * @param $device
     * @return array
     */
    protected function formatSelectedDevice($device)
    {
        return [
            'id'           => (int)$device->id,
            'name'         => $device->name,
            'plate_number' => $device->plate_number,
        ];
    }

    /**
     * @param LengthAwarePaginator $paginator
     * @return array
     */
    protected function paginationMeta(LengthAwarePaginator $paginator)
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page'     => (int)$paginator->perPage(),
            'total'        => (int)$paginator->total(),
            'last_page'    => (int)$paginator->lastPage(),
            'from'         => $paginator->firstItem(),
            'to'           => $paginator->lastItem(),
        ];
    }

    /**
     * Last location report: the latest position of every vehicle (the web "Vehicle Last Location Report").
     *
     *   device_id           one vehicle (empty / 0 = all vehicles)
     *   search_phrase       vehicle name or plate
     *   range               all (default), today, yesterday, last7 or custom: which last location times to keep
     *   from_date, to_date  Y-m-d, only with range=custom
     *   limit, page         paging of the vehicles (default 25)
     *
     * The answer keeps the older { success, response: { data, pagination } } shape. Addresses are looked up
     * only for the vehicles of the requested page (cached 30 days).
     */
    public function lastlocation()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);

        $devicesList = $this->user->accessibleDevices()
            ->with('traccar', 'users.client')
            ->get(['id', 'name', 'imei', 'plate_number', 'device_model', 'vin', 'object_owner', 'installation_date', 'traccar_device_id']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        if ($deviceId) {
            $devicesList = $devicesList->where('id', $deviceId);
        }

        $devicesList = $devicesList->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        // ---- date range on the last location time ----
        $range = request('range', 'all');
        if (!in_array($range, ['all', 'today', 'yesterday', 'last7', 'custom']))
            $range = 'all';

        $today = Carbon::parse(\App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d'));

        switch ($range) {
            case 'today':
                $fromDate = $today->copy();
                $toDate   = $today->copy();
                break;
            case 'yesterday':
                $fromDate = $today->copy()->subDay();
                $toDate   = $today->copy()->subDay();
                break;
            case 'last7':
                $fromDate = $today->copy()->subDays(6);
                $toDate   = $today->copy();
                break;
            default:
                $fromDate = Carbon::parse($this->reportYmd(request('from_date')) ?: $today->format('Y-m-d'))->startOfDay();
                $toDate   = Carbon::parse($this->reportYmd(request('to_date')) ?: $today->format('Y-m-d'))->startOfDay();
        }

        if ($fromDate->gt($toDate)) {
            list($fromDate, $toDate) = [$toDate, $fromDate];
        }

        $rangeFromTs = null;
        $rangeToTs   = null;
        if ($range !== 'all') {
            $rangeFromTs = strtotime(\App\Support\ReportTime::from($fromDate->format('Y-m-d') . ' 00:00:00'));
            $rangeToTs   = strtotime(\App\Support\ReportTime::from($toDate->format('Y-m-d') . ' 23:59:59'));
        }

        $timeoutMinutes = (int) settings('main_settings.default_object_online_timeout');
        if ($timeoutMinutes < 1) $timeoutMinutes = 5;

        $now = Carbon::now();

        $cacheKey = $this->reportRowsCacheKey('lastlocation', $devicesList, [$rangeFromTs, $rangeToTs, $timeoutMinutes]);
        $rows = $this->reportRemember($cacheKey, 60, function () use ($devicesList, $rangeFromTs, $rangeToTs, $timeoutMinutes, $now) {
            $rows = [];

            foreach ($devicesList as $device) {
                $lastLocTime = null;
                $lat = null;
                $lng = null;

                $status = $device->getStatus();

                if ($status !== 'online' && $device->traccar && $device->traccar->server_time && substr($device->traccar->server_time, 0, 4) !== '0000') {
                    $srvCarbon = Carbon::parse($device->traccar->server_time);
                    if ($srvCarbon->diffInMinutes($now) <= $timeoutMinutes) {
                        $status = 'online';
                    }
                }

                if ($device->traccar) {
                    $serverTime = $device->traccar->server_time;
                    if ($serverTime && substr($serverTime, 0, 4) !== '0000') {
                        $lastLocTime = $serverTime;
                    }

                    $lat = $device->traccar->lastValidLatitude ?? null;
                    $lng = $device->traccar->lastValidLongitude ?? null;

                    if (!$lat || !$lng || ($lat == 0 && $lng == 0)) {
                        $lat = $lng = null;
                    }
                }

                // date filter: keep only vehicles whose last location time is inside the range
                if ($rangeFromTs !== null) {
                    $ts = $lastLocTime !== null ? strtotime($lastLocTime) : false;
                    if (!$ts || $ts < $rangeFromTs || $ts > $rangeToTs) {
                        continue;
                    }
                }

                $customer = null;
                if ($device->users && $device->users->count() > 0) {
                    $names = $device->users->map(function ($u) {
                        if ($u->client) {
                            return trim($u->client->first_name . ' ' . $u->client->last_name);
                        }
                        return $u->email;
                    })->filter()->values();
                    $customer = $names->count() > 0 ? $names->implode(', ') : null;
                } elseif ($device->object_owner) {
                    $customer = $device->object_owner;
                }

                $rows[] = [
                    'vehicle'           => $device->name,
                    'plate_number'      => $device->plate_number ?? null,
                    'customer'          => $customer,
                    'model'             => $device->device_model ?? null,
                    'chassis_no'        => $device->vin ?? null,
                    'installation_date' => $device->installation_date ?? null,
                    'status'            => $status,
                    'last_loc_time'     => $lastLocTime, // as the web report shows it (already server / Bangladesh time)
                    'nearby'            => null,
                    'latitude'          => $lat,
                    'longitude'         => $lng,
                ];
            }

            return $rows;
        });

        $limit = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $page   = \Illuminate\Pagination\Paginator::resolveCurrentPage();
        $total  = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

        // look up addresses only for the vehicles shown on this page
        foreach ($sliced as &$sRow) {
            if ($sRow['latitude'] !== null && $sRow['longitude'] !== null) {
                try {
                    $address = $this->tripAddress($sRow['latitude'], $sRow['longitude']);
                    $sRow['nearby'] = $address ?: null;
                } catch (\Exception $e) {
                    $sRow['nearby'] = null;
                }
            }
        }
        unset($sRow);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        return response()->json([
            'success'  => true,
            'message'  => 'Vehicle Last Location Report',
            'response' => [
                'data'         => $items->items(),
                'pagination'   => $this->paginationMeta($items),
                'search'       => $search ?: null,
                'device_id'    => $deviceId ?: null,
                'range'        => $range,
                'from_date'    => $fromDate->format('Y-m-d'),
                'to_date'      => $toDate->format('Y-m-d'),
                'generated_at' => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
            ],
        ]);
    }

    public function activity()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $minDist  = (float) request('min_distance', 0);
        $fromDate = request('from_date', date('Y-m-d'));
        $toDate   = request('to_date', date('Y-m-d'));

        $from = Carbon::parse($fromDate)->startOfDay();
        $to   = Carbon::parse($toDate)->endOfDay();

        $devicesList = $this->user->accessibleDevices()
            ->with('traccar', 'users.client')
            ->get(['id', 'name', 'imei', 'plate_number', 'object_owner', 'traccar_device_id']);

        // full list for the vehicle dropdown (before search / vehicle filters), sorted like the web report
        $allDevices = $devicesList->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        if ($deviceId) {
            $devicesList = $devicesList->where('id', (int)$deviceId);
        }

        // same calculation as the web vehicle activity report
        $gapThreshold = 300;
        $cacheKey = $this->reportRowsCacheKey('activity-api', $devicesList, [(string) $from, (string) $to, $minDist, $gapThreshold]);
        $rows = $this->reportRemember($cacheKey, 60, function () use ($devicesList, $from, $to, $minDist) {
            $rows = [];

            foreach ($devicesList as $device) {
                $customer = null;
                if ($device->users && $device->users->count() > 0) {
                    $names = $device->users->map(function ($u) {
                        if ($u->client) {
                            return trim($u->client->first_name . ' ' . $u->client->last_name);
                        }
                        return $u->email;
                    })->filter()->values();
                    $customer = $names->count() > 0 ? $names->implode(', ') : null;
                } elseif ($device->object_owner) {
                    $customer = $device->object_owner;
                }

                $lastSeen = null;
                if ($device->traccar && $device->traccar->server_time && substr($device->traccar->server_time, 0, 4) !== '0000') {
                    $lastSeen = Carbon::parse($device->traccar->server_time)->toDateTimeString();
                }

                $row = [
                    'customer'    => $customer,
                    'bstid'       => $device->name,
                    'vrn'         => $device->plate_number ?? null,
                    'start_time'  => null,
                    'end_time'    => null,
                    'duration'    => null,
                    'distance'    => null,
                    'overspeed'   => null,
                    'trips'       => 0,
                    'trip_duration' => null,
                    'earliest_landmark' => null,
                    'latest_landmark'   => null,
                    'last_seen'   => $lastSeen,
                    // internal, removed before output
                    'distance_km'  => 0,
                    'stop_seconds' => 0,
                ];

                if ($device->traccar) {
                    $positions = $device->positions()
                        ->where('valid', '>', 0)
                        ->where('time', '>=', $from)
                        ->where('time', '<=', $to)
                        ->orderBy('time')
                        ->get(['time', 'speed', 'latitude', 'longitude']);

                    if ($positions->count() > 0) {
                        // time between the first and last position of the period
                        $spanSeconds = max(0, strtotime((string) $positions->last()->time) - strtotime((string) $positions->first()->time));
                        $row['stop_seconds'] = $spanSeconds;

                        $trips = [];
                        $tripStart = null;
                        $tripPositions = [];
                        $minSpeed = 3;

                        foreach ($positions as $pos) {
                            $speed = (float) $pos->speed;
                            if ($speed > $minSpeed) {
                                if ($tripStart === null) {
                                    $tripStart = Carbon::parse($pos->time);
                                    $tripPositions = [$pos];
                                } else {
                                    $tripPositions[] = $pos;
                                }
                            } else {
                                if ($tripStart !== null) {
                                    $trip = $this->finalizeTrip($tripStart, $tripPositions, false);
                                    if ($trip) $trips[] = $trip;
                                    $tripStart = null;
                                    $tripPositions = [];
                                }
                            }
                        }

                        if ($tripStart !== null) {
                            $trip = $this->finalizeTrip($tripStart, $tripPositions, false);
                            if ($trip) $trips[] = $trip;
                        }

                        if (count($trips) > 0) {
                            $totalDist = 0;
                            $totalDuration = 0;
                            $firstTrip = $trips[0];
                            $lastTrip = $trips[count($trips) - 1];

                            foreach ($trips as $trip) {
                                $totalDist += $trip['distance'];
                                list($h, $m, $s) = explode(':', $trip['duration']);
                                $totalDuration += ((int)$h * 3600) + ((int)$m * 60) + (int)$s;
                            }

                            if ($minDist > 0 && $totalDist < $minDist) continue;

                            $row['start_time']   = $firstTrip['start_time'];
                            $row['end_time']     = $lastTrip['end_time'];
                            $row['duration']     = $this->reportHms($totalDuration);
                            $row['distance']     = round($totalDist, 2);
                            $row['trips']        = count($trips);
                            $row['trip_duration'] = round($totalDuration / 3600, 2);
                            // addresses are looked up later, only for the rows on the requested page
                            $row['earliest_coords'] = [$firstTrip['from_lat'], $firstTrip['from_lng']];
                            $row['latest_coords']   = [$lastTrip['to_lat'], $lastTrip['to_lng']];
                            $row['distance_km']     = round($totalDist, 2);
                            // stopped = whole period minus time spent driving
                            $row['stop_seconds']    = max(0, $spanSeconds - $totalDuration);
                        }
                    }
                }

                $rows[] = $row;
            }

            return $rows;
        });

        // summary cards (all rows, not only this page)
        $stopSeconds = (int) array_sum(array_column($rows, 'stop_seconds'));
        $summary = [
            'vehicles'     => count($rows),
            'trips'        => array_sum(array_column($rows, 'trips')),
            'distance'     => round(array_sum(array_column($rows, 'distance_km')), 2),
            'stop_seconds' => $stopSeconds,
            'stop_time'    => $this->reportHms($stopSeconds),
        ];

        $limit = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $page   = \Illuminate\Pagination\Paginator::resolveCurrentPage();
        $total  = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

        foreach ($sliced as &$sRow) {
            if (!empty($sRow['earliest_coords'])) {
                $address = $this->tripAddress($sRow['earliest_coords'][0], $sRow['earliest_coords'][1]);
                $sRow['earliest_landmark'] = $address === '-' ? null : $address;
            }
            if (!empty($sRow['latest_coords'])) {
                $address = $this->tripAddress($sRow['latest_coords'][0], $sRow['latest_coords'][1]);
                $sRow['latest_landmark'] = $address === '-' ? null : $address;
            }
            unset($sRow['earliest_coords'], $sRow['latest_coords'], $sRow['distance_km'], $sRow['stop_seconds']);
        }
        unset($sRow);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        return response()->json([
            'success'  => true,
            'message'  => 'Vehicle Activity Report',
            'response' => [
                'data'         => $items->items(),
                'pagination'   => $this->paginationMeta($items),
                'summary'      => $summary,
                'generated_at' => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
                'devices_list' => $this->formatDevicesList($allDevices),
                'filters'      => [
                    'search'       => $search ?: null,
                    'device_id'    => $deviceId ? (int)$deviceId : null,
                    'min_distance' => $minDist,
                    'from_date'    => $fromDate,
                    'to_date'      => $toDate,
                ],
            ],
        ]);
    }

    public function movementSummary()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $limit    = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        // ---- date range in the user's time zone, like the web movement report ----
        // "month" works as before (default: the current month); from_date / to_date can be used instead.
        $today = \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');

        $fromDate = request('from_date');
        $toDate   = request('to_date');
        $month    = request('month');

        if (!$fromDate && !$toDate) {
            if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                $month = substr($today, 0, 7);
            }
            $fromDate = $month . '-01';
            $toDate   = Carbon::parse($fromDate)->endOfMonth()->format('Y-m-d');
        }

        $fromDate = $this->reportYmd($fromDate) ?: $today;
        $toDate   = $this->reportYmd($toDate) ?: $today;

        if ($fromDate > $toDate) {
            list($fromDate, $toDate) = [$toDate, $fromDate];
        }

        // at most 62 days per report
        $maxDays = 62;
        if (Carbon::parse($fromDate)->diffInDays(Carbon::parse($toDate)) >= $maxDays) {
            $fromDate = Carbon::parse($toDate)->subDays($maxDays - 1)->format('Y-m-d');
        }

        $utcFrom = \App\Support\ReportTime::from($fromDate . ' 00:00:00');
        $utcTo   = \App\Support\ReportTime::from($toDate . ' 23:59:59');

        $allDevices = $this->user->accessibleDevices()->with('traccar')
            ->get(['id', 'name', 'plate_number', 'traccar_device_id'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $devicesList = $allDevices;

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            })->values();
        }

        $dropdownList   = $devicesList;
        $selectedDevice = $deviceId ? $allDevices->firstWhere('id', $deviceId) : null;

        if ($deviceId) {
            $devicesList = $devicesList->where('id', $deviceId)->values();
        }

        // local dates in the range (a single vehicle lists every day, "all vehicles" lists days with data)
        $rangeDays = [];
        for ($d = Carbon::parse($fromDate); $d->format('Y-m-d') <= $toDate; $d->addDay()) {
            $rangeDays[] = $d->format('Y-m-d');
        }

        $minMoveSpeed = 3;
        $cacheKey = $this->reportRowsCacheKey('movement-summary-api', $devicesList, [$utcFrom, $utcTo, $rangeDays, (bool) $selectedDevice, $minMoveSpeed]);
        $cached = $this->reportRemember($cacheKey, 60, function () use ($devicesList, $utcFrom, $utcTo, $rangeDays, $selectedDevice, $minMoveSpeed) {
            $rows = [];
            $summary = ['vehicles' => 0, 'trips' => 0, 'distance' => 0, 'operating_seconds' => 0];

            // MotoTrack: the stored km hours of every listed vehicle in one query (Tobuli\Services\DeviceDistance)
            \Tobuli\Services\DeviceDistance::instance()->preload($devicesList->pluck('id')->all(), $utcFrom, $utcTo);

            foreach ($devicesList as $device) {
                $summary['vehicles']++;

                if (!$device->traccar)
                    continue;

                // one pass over the device's positions, grouped by local day
                $days = [];

                try {
                    $positions = $device->positions()
                        ->where('valid', '>', 0)
                        ->where('time', '>=', $utcFrom)
                        ->where('time', '<=', $utcTo)
                        ->orderBy('time')
                        ->select(['time', 'speed', 'latitude', 'longitude', 'distance', 'other'])
                        ->cursor();

                    foreach ($positions as $pos) {
                        $utcTime   = (string) $pos->getAttributes()['time'];
                        $localTime = \App\Support\ReportTime::show($utcTime, 'Y-m-d H:i:s');
                        $day       = substr($localTime, 0, 10);
                        $speed     = (float) $pos->speed;
                        $other     = (string) ($pos->getAttributes()['other'] ?? '');

                        if (!isset($days[$day])) {
                            $days[$day] = [
                                'start' => $localTime, 'end' => $localTime,
                                'start_ts' => strtotime($utcTime), 'end_ts' => strtotime($utcTime),
                                'distance' => 0, 'max_speed' => 0, 'speed_sum' => 0, 'speed_n' => 0,
                                'trips' => 0, 'moving_seconds' => 0, 'in_trip' => false, 'trip_start_ts' => null, 'last_ts' => null,
                                'ignition' => false,
                                'first_lat' => $pos->latitude, 'first_lng' => $pos->longitude, 'first_other' => $other,
                            ];
                        }

                        $g  = &$days[$day];
                        $ts = strtotime($utcTime);

                        $g['end']      = $localTime;
                        $g['end_ts']   = $ts;
                        $g['last_lat'] = $pos->latitude;
                        $g['last_lng'] = $pos->longitude;
                        $g['last_other'] = $other;
                        $g['max_speed'] = max($g['max_speed'], $speed);

                        if ($speed > $minMoveSpeed) {
                            $g['speed_sum'] += $speed;
                            $g['speed_n']++;
                            if (!$g['in_trip']) {
                                $g['in_trip'] = true;
                                $g['trip_start_ts'] = $ts;
                                $g['trips']++;
                            }
                        } elseif ($g['in_trip']) {
                            $g['in_trip'] = false;
                            $g['moving_seconds'] += max(0, $ts - $g['trip_start_ts']);
                        }

                        if (!$g['ignition'] && preg_match('/<(ignition|acc)>\s*(true|1)\s*</i', $other)) {
                            $g['ignition'] = true;
                        }

                        $g['last_ts'] = $ts;
                        unset($g);
                    }
                } catch (\Exception $e) {
                    $days = [];
                }

                // MotoTrack: km by the same rules as Playback (Tobuli\Services\DeviceDistance), not SUM(positions.distance)
                foreach (\Tobuli\Services\DeviceDistance::instance()->daily($device, $utcFrom, $utcTo) as $kmDay => $kmRow) {
                    if (isset($days[$kmDay])) {
                        $days[$kmDay]['distance'] = $kmRow['km'];
                    }
                }

                $dayKeys = $selectedDevice ? $rangeDays : array_keys($days);

                foreach ($dayKeys as $day) {
                    $g = $days[$day] ?? null;

                    if (!$g) {
                        $rows[] = [
                            'bst_id'          => $device->name,
                            'vrn'             => $device->plate_number ?: '-',
                            'vehicle_name'    => $device->name,
                            'date'            => $day,
                            'start_time'      => '-',
                            'end_time'        => '-',
                            'duration'        => '-',
                            'max_speed'       => 0,
                            'avg_speed'       => 0,
                            'distance'        => 0,
                            'system_distance' => 0,
                            'trips'           => 0,
                            'move_type'       => 'No Data',
                            'start_lat'       => null, 'start_lng' => null, 'end_lat' => null, 'end_lng' => null,
                            'start_landmark'  => '-',
                            'end_landmark'    => '-',
                        ];
                        continue;
                    }

                    if ($g['in_trip']) {
                        $g['moving_seconds'] += max(0, $g['last_ts'] - $g['trip_start_ts']);
                    }

                    $spanSeconds = max(0, $g['end_ts'] - $g['start_ts']);
                    $distance    = round($g['distance'], 2);

                    // odometer difference (the "System Distance")
                    $systemDistance = 0;
                    $firstKm = $this->reportXmlNumber($g['first_other'], 'totaldistance') / 1000;
                    $lastKm  = $this->reportXmlNumber($g['last_other'] ?? '', 'totaldistance') / 1000;
                    if ($lastKm > $firstKm) {
                        $systemDistance = round($lastKm - $firstKm, 2);
                    }

                    if ($g['trips'] > 0 && $distance > 0) {
                        $moveType = 'Moving';
                    } elseif ($g['ignition']) {
                        $moveType = 'Idle';
                    } else {
                        $moveType = 'Stopped';
                    }

                    $summary['trips']             += $g['trips'];
                    $summary['distance']          += $distance;
                    $summary['operating_seconds'] += $g['moving_seconds'];

                    $rows[] = [
                        'bst_id'          => $device->name,
                        'vrn'             => $device->plate_number ?: '-',
                        'vehicle_name'    => $device->name,
                        'date'            => $day,
                        'start_time'      => substr($g['start'], 0, 19),
                        'end_time'        => substr($g['end'], 0, 19),
                        'duration'        => $this->reportHms($spanSeconds),
                        'max_speed'       => round($g['max_speed'], 0),
                        'avg_speed'       => $g['speed_n'] ? round($g['speed_sum'] / $g['speed_n'], 2) : 0,
                        'distance'        => $distance,
                        'system_distance' => $systemDistance,
                        'trips'           => $g['trips'],
                        'move_type'       => $moveType,
                        'start_lat'       => $g['first_lat'],
                        'start_lng'       => $g['first_lng'],
                        'end_lat'         => $g['last_lat'] ?? $g['first_lat'],
                        'end_lng'         => $g['last_lng'] ?? $g['first_lng'],
                        'start_landmark'  => '-',
                        'end_landmark'    => '-',
                    ];
                }
            }

            return ['rows' => $rows, 'summary' => $summary];
        });
        $rows    = $cached['rows'];
        $summary = $cached['summary'];

        $summary['distance']       = round($summary['distance'], 2);
        $summary['operating_time'] = $this->reportHms((int) $summary['operating_seconds']);

        $page   = Paginator::resolveCurrentPage();
        $total  = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

        // addresses only for the rows on the requested page
        foreach ($sliced as &$sRow) {
            if ($sRow['start_lat'] && $sRow['start_lng']) {
                $sRow['start_landmark'] = $this->tripAddress($sRow['start_lat'], $sRow['start_lng']);
            }
            if ($sRow['end_lat'] && $sRow['end_lng']) {
                $sRow['end_landmark'] = $this->tripAddress($sRow['end_lat'], $sRow['end_lng']);
            }
        }
        unset($sRow);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        return response()->json([
            'success'  => true,
            'message'  => 'Movement Summary Report',
            'response' => [
                'data'         => $items->items(),
                'pagination'   => $this->paginationMeta($items),
                'summary'      => $summary,
                'generated_at' => \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'd M Y h:i A'),
                'devices_list' => $this->formatDevicesList($dropdownList),
                'filters'      => [
                    'search'    => $search ?: null,
                    'device_id' => $deviceId ? (int)$deviceId : null,
                    'month'     => substr($fromDate, 0, 7),
                    'from_date' => $fromDate,
                    'to_date'   => $toDate,
                ],
            ],
        ]);
    }
}
