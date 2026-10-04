<?php namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use CustomFacades\GeoLocation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

class DistanceReportController extends Controller
{
    public function monthly()
    {
        $month = request('month', date('Y-m'));

        if ( ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        } else {
            list($year, $number) = explode('-', $month);

            if ( (int)$number < 1 || (int)$number > 12 || (int)$year != Carbon::now()->year ) {
                $month = date('Y-m');
            }
        }

        $search  = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $limit   = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        // ---- same calculation as the web monthly report: the month in the user's time zone ----
        $monthStart = Carbon::parse($month . '-01')->startOfMonth()->startOfDay();
        $daysCount  = $monthStart->daysInMonth;
        $monthEnd   = $monthStart->copy()->endOfMonth()->startOfDay();

        $utcFrom = \Formatter::time()->reverse($monthStart->format('Y-m-d') . ' 00:00:00');
        $utcTo   = \Formatter::time()->reverse($monthEnd->format('Y-m-d') . ' 23:59:59');

        // columns: every date of the month
        $dates = [];
        for ($d = $monthStart->copy(); $d->lte($monthEnd); $d->addDay()) {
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

        foreach ($list as $device) {
            $dayKm = [];

            if ($device->traccar) {
                // same cache key / format as the web report, so both share the aggregates
                $cacheKey = 'distance-report:monthly:v1:' . $this->user->id . ':' . $device->id . ':'
                    . sha1(json_encode([$device->traccar_device_id, $utcFrom, $utcTo]));

                $rows = $this->reportRemember($cacheKey, 60, function () use ($device, $utcFrom, $utcTo) {
                    try {
                        return $device->positions()
                            ->where('valid', '>', 0)
                            ->where('time', '>=', $utcFrom)
                            ->where('time', '<=', $utcTo)
                            ->selectRaw('DATE_FORMAT(time, "%Y-%m-%d %H:00:00") AS h, SUM(distance) AS km')
                            ->groupBy('h')
                            ->pluck('km', 'h')->all();
                    } catch (\Exception $e) {
                        // a failed query must not be cached as an empty report
                        return null;
                    }
                });

                foreach ($rows ?? [] as $hour => $km) {
                    $local = \Formatter::time()->convert($hour, 'Y-m-d');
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
        foreach ($dates as $i => $date) {
            $dayTotalsByDay[$i + 1] = round($dayTotals[$date], 2);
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
            foreach ($dates as $i => $date) {
                $rowDays[$i + 1] = $dayKm[$date] ?? 0;
            }

            $rows[] = [
                'device_id'    => (int)$device->id,
                'name'         => $device->name,
                'plate_number' => $device->plate_number,
                'days'         => $rowDays,
                'total'        => $totals[$device->id] ?? 0,
            ];
        }

        $days = [];
        for ($day = 1; $day <= $daysCount; $day++) {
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

        return response()->json([
            'status' => 1,
            'month'  => $month,
            'days'   => $days,
            'months' => $months,
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $rows,
            // km of all vehicles in the filter, per day number (1..N) and for the whole month
            'day_totals'      => $dayTotalsByDay,
            'fleet_total'     => $fleetTotal,
        ]);
    }

    public function hourly()
    {
        $search  = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $limit   = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        // ---- same calculation as the web hourly report: the range is in the user's time zone ----
        $today = \Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d');
        $from  = request('date_from', $today . ' 00:00');
        $to    = request('date_to', $today . ' 23:59');

        $from = Carbon::parse($from);
        $to   = Carbon::parse($to);

        if ($to < $from) {
            $tmp  = $from;
            $from = $to;
            $to   = $tmp;
        }

        $maxDays = 62;
        if ($from->diffInDays($to) >= $maxDays) {
            $from = $to->copy()->subDays($maxDays - 1)->startOfDay();
        }

        $utcFrom = \Formatter::time()->reverse($from->format('Y-m-d H:i:00'));
        $utcTo   = \Formatter::time()->reverse($to->format('Y-m-d H:i:59'));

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

        foreach ($devicesList as $device) {
            if (!$device->traccar)
                continue;

            try {
                // same cache key / format as the web report
                $cacheKey = 'distance-report:hourly:v1:' . $this->user->id . ':' . $device->id . ':'
                    . sha1(json_encode([$device->traccar_device_id, $utcFrom, $utcTo]));
                $rows = $this->reportRemember($cacheKey, 60, function () use ($device, $utcFrom, $utcTo) {
                    return $device->positions()
                        ->where('valid', '>', 0)
                        ->where('time', '>=', $utcFrom)
                        ->where('time', '<=', $utcTo)
                        ->selectRaw('DATE_FORMAT(time, "%Y-%m-%d %H:00:00") AS h, SUM(distance) AS km, MAX(speed) AS mx, MIN(speed) AS mn')
                        ->groupBy('h')
                        ->orderBy('h')
                        ->toBase()->get()->all();
                });
            } catch (\Exception $e) {
                $rows = [];
            }

            foreach ($rows as $row) {
                $mx = round((float) $row->mx, 2);
                $mn = round((float) $row->mn, 2);
                if ($mx == 0 && $mn == 0) continue;

                $key = \Formatter::time()->convert($row->h, 'Y-m-d H:00:00');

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
                'hour_start' => $start->format('H:i'),
                'hour_end'   => $end->format('H:i'),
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
                'max_speed'  => $totals['max'],
            ],
        ]);
    }

    public function daily()
    {
        $month = request('month', date('Y-m'));

        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        } else {
            list($year, $number) = explode('-', $month);
            if ((int)$number < 1 || (int)$number > 12) {
                $month = date('Y-m');
            }
        }

        $search  = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $limit   = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'traccar_device_id']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $rows = [];
        $months = [];
        $year = Carbon::now()->year;
        for ($n = 1; $n <= 12; $n++) {
            $months[] = [
                'value' => sprintf('%d-%02d', $year, $n),
                'label' => Carbon::create($year, $n, 1)->format('M Y'),
            ];
        }

        if ($selectedDevice && $selectedDevice->traccar) {
            $monthStart = Carbon::parse($month . '-01')->startOfMonth()->startOfDay();
            $monthEnd   = $monthStart->copy()->addMonth();

            $dailyData = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $monthStart)
                ->where('time', '<', $monthEnd)
                ->selectRaw('DATE(time) AS d, SUM(distance) AS km, MIN(time) AS start_time, MAX(time) AS end_time')
                ->groupBy('d')
                ->orderBy('d')
                ->get();

            $daysInMonth = $monthStart->daysInMonth;
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date = $monthStart->copy()->day($day);
                $dateStr = $date->format('Y-m-d');
                $found = $dailyData->firstWhere('d', $dateStr);

                if ($found && (float) $found->km > 0) {
                    $start = Carbon::parse($found->start_time);
                    $end   = Carbon::parse($found->end_time);
                    $dur   = $end->timestamp - $start->timestamp;

                    $rows[] = [
                        'date'       => $date,
                        'km'         => round((float) $found->km, 2),
                        'start_time' => $start,
                        'end_time'   => $end,
                        'duration'   => $dur,
                    ];
                }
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
                'start_time'      => $row['start_time']->format('h:i:s A'),
                'end_time'        => $row['end_time']->format('h:i:s A'),
                'duration'        => $row['duration'],
                'duration_format' => sprintf('%02d:%02d:%02d', $h, $m, $s),
            ];
        }

        $distanceTotals = $selectedDevice ? app(\Tobuli\Services\DeviceDistanceTotals::class)->forDevice($selectedDevice) : null;

        return response()->json([
            'status' => 1,
            'month'  => $month,
            'months' => $months,
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $itemsRows,
            // today_km: KM travelled today (user time zone)
            // total_km: KM since the GPS was installed (total_since); total_source says where that date came from
            'distance_summary' => $distanceTotals,
        ]);
    }

    public function location()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $limit    = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        $date = request('date', date('Y-m-d'));

        if ( ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
            $date = date('Y-m-d');

        $fromTime = request('from_time', '00:00');
        $toTime   = request('to_time', '23:59');

        if ( ! preg_match('/^\d{1,2}:\d{2}$/', $fromTime) || ! preg_match('/^\d{1,2}:\d{2}$/', $toTime)) {
            $fromTime = '00:00';
            $toTime   = '23:59';
        }

        $from = Carbon::parse($date . ' ' . $fromTime);
        $to   = Carbon::parse($date . ' ' . $toTime);

        if ($to < $from) {
            $tmp  = $from;
            $from = $to;
            $to   = $tmp;
        }

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'traccar_device_id']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $items = null;

        if ($selectedDevice && $selectedDevice->traccar) {
            $subQuery = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->selectRaw('MIN(time) AS min_time')
                ->groupByRaw('DATE_FORMAT(time, "%Y-%m-%d %H:%i:00")')
                ->orderByRaw('MIN(time)');

            $total = (clone $subQuery)->count();
            $minTimes = $subQuery->skip(($limit * (Paginator::resolveCurrentPage() - 1)))->take($limit)->pluck('min_time');

            $items = new LengthAwarePaginator(
                $minTimes->isEmpty() ? [] : $selectedDevice->positions()->whereIn('time', $minTimes->toArray())->orderBy('time')->get(),
                $total, $limit, Paginator::resolveCurrentPage(),
                ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
            );
        }

        $itemsRows = [];

        if ($items) {
            foreach ($items as $item) {
                $nearBy = '-';
                try {
                    $geo = GeoLocation::byCoordinates($item->latitude, $item->longitude);
                    if ($geo) {
                        $arr    = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                        $nearBy = (isset($arr['address']) && $arr['address']) ? $arr['address'] : '-';
                    }
                } catch (\Exception $e) {
                    $nearBy = '-';
                }

                $itemsRows[] = [
                    'vehicle'     => $selectedDevice ? $selectedDevice->name . ($selectedDevice->plate_number ? ' (' . $selectedDevice->plate_number . ')' : '') : '',
                    'date'        => Carbon::parse($item->time)->format('Y-m-d'),
                    'clock_time'  => Carbon::parse($item->server_time ?: $item->time)->format('H:i:s'),
                    'device_time' => Carbon::parse($item->device_time ?: $item->time)->format('H:i:s'),
                    'latitude'    => round((float) $item->latitude, 6),
                    'longitude'   => round((float) $item->longitude, 6),
                    'nearby'      => $nearBy,
                    'speed'       => round((float) $item->speed, 2),
                    'map_url'     => 'https://maps.google.com/?q=' . $item->latitude . ',' . $item->longitude,
                ];
            }
        }

        return response()->json([
            'status' => 1,
            'date'     => $date,
            'from_time' => $fromTime,
            'to_time'   => $toTime,
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $items ? $this->paginationMeta($items) : null,
            'items'           => $itemsRows,
        ]);
    }

    public function objects()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);

        // ---- same calculation as the web engine report: dates in the user's time zone ----
        // "date" (from) as before, plus the optional "to_date" and "time_range" the web report has.
        $today  = \Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d');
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
            $start = strtotime(\Formatter::time()->reverse($day . ' ' . $winFrom . ':00'));
            $end   = strtotime(\Formatter::time()->reverse($day . ' ' . $winTo . ($winTo === '23:59' ? ':59' : ':00')));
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
                            'from'     => \Formatter::time()->convert(date('Y-m-d H:i:s', $m[1]), 'Y-m-d H:i:s'),
                            'to'       => \Formatter::time()->convert(date('Y-m-d H:i:s', $m[2]), 'Y-m-d H:i:s'),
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
                'from'     => Carbon::parse($seg['from'])->format('d M Y H:i:s'),
                'to'       => Carbon::parse($seg['to'])->format('d M Y H:i:s'),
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
            'devices_list'   => $this->formatDevicesList($dropdownList),
            'selected_device'=> $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'     => $this->paginationMeta($items),
            'items'          => $itemsRows,
        ]);
    }

    public function speed()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $limit    = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        $date = request('date', date('Y-m-d'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
            $date = date('Y-m-d');

        $fromTime = request('from_time', '00:00');
        $toTime   = request('to_time', '23:59');

        if (!preg_match('/^\d{1,2}:\d{2}$/', $fromTime) || !preg_match('/^\d{1,2}:\d{2}$/', $toTime)) {
            $fromTime = '00:00';
            $toTime   = '23:59';
        }

        $from = Carbon::parse($date . ' ' . $fromTime);
        $to   = Carbon::parse($date . ' ' . $toTime);

        if ($to < $from) {
            $tmp  = $from;
            $from = $to;
            $to   = $tmp;
        }

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'traccar_device_id']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $chartData = ['labels' => [], 'max' => [], 'avg' => [], 'min' => []];
        $rows = [];
        $speedSummary = null;

        if ($selectedDevice && $selectedDevice->traccar) {
            $positions = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->selectRaw('MAX(speed) AS mx, AVG(speed) AS av, MIN(speed) AS mn, COUNT(*) AS cnt, DATE_FORMAT(time, "%H:%i") AS t')
                ->groupBy('t')
                ->orderByRaw('MIN(time)')
                ->get();

            // overall min / max / average for the whole range; the average is weighted by positions per minute
            if ($positions->count()) {
                $positionCount = (int) $positions->sum('cnt');
                $speedSummary = [
                    'max_speed' => round((float) $positions->max('mx'), 2),
                    'min_speed' => round((float) $positions->min('mn'), 2),
                    'avg_speed' => $positionCount
                        ? round($positions->sum(function ($p) { return (float) $p->av * (int) $p->cnt; }) / $positionCount, 2)
                        : 0,
                ];
            }

            foreach ($positions as $pos) {
                $mx = round((float) $pos->mx, 2);
                $av = round((float) $pos->av, 2);
                $mn = round((float) $pos->mn, 2);

                $chartData['labels'][] = $pos->t;
                $chartData['max'][]    = $mx;
                $chartData['avg'][]    = $av;
                $chartData['min'][]    = $mn;

                $rows[] = [
                    'time' => $pos->t,
                    'max'  => $mx,
                    'avg'  => $av,
                    'min'  => $mn,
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

        $itemsRows = $items->getCollection()->map(function ($row) {
            return [
                'time' => $row['time'],
                'max_speed'  => $row['max'],
                'avg_speed'  => $row['avg'],
                'min_speed'  => $row['min'],
            ];
        })->values()->all();

        return response()->json([
            'status'         => 1,
            'date'           => $date,
            'from_time'      => $fromTime,
            'to_time'        => $toTime,
            'devices_list'   => $this->formatDevicesList($devicesList),
            'selected_device'=> $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'     => $this->paginationMeta($items),
            'chart'          => $chartData,
            'items'          => $itemsRows,
            // overall km/h over the whole date and time range (null when there is no data)
            'speed_summary'  => $speedSummary,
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
        $today     = $tripLocal ? date('Y-m-d') : \Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d');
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
            $utcFrom = \Formatter::time()->reverse($utcFrom);
            $utcTo   = \Formatter::time()->reverse($utcTo);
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
            $cacheKey = 'distance-report:trip:v1:' . $this->user->id . ':' . $selectedDevice->id . ':'
                . sha1(json_encode([$selectedDevice->traccar_device_id, $utcFrom, $utcTo, date_default_timezone_get()]));

            $rows = $this->reportRemember($cacheKey, 60, function () use ($selectedDevice, $utcFrom, $utcTo) {
                $positions = $selectedDevice->positions()
                    ->where('valid', '>', 0)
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
            'avg_speed' => $totalSeconds > 0 ? round($totalKm / ($totalSeconds / 3600), 2) : 0,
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
                $sRow['start_time'] = \Formatter::time()->convert($sRow['start_time'], 'Y-m-d H:i:s');
                $sRow['end_time']   = \Formatter::time()->convert($sRow['end_time'], 'Y-m-d H:i:s');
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

    private function buildTrips($positions, $resolveAddresses = true)
    {
        $rows = [];
        $minSpeed = 3;
        $tripStart = null;
        $tripPositions = [];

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
                    $trip = $this->finalizeTrip($tripStart, $tripPositions, $resolveAddresses);
                    if ($trip) $rows[] = $trip;
                }
                $tripStart = null;
                $tripPositions = [];
            }
        }

        if ($tripStart !== null) {
            $trip = $this->finalizeTrip($tripStart, $tripPositions, $resolveAddresses);
            if ($trip) $rows[] = $trip;
        }

        return $rows;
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

    public function lastlocation()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = request('device_id');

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
            $devicesList = $devicesList->where('id', (int)$deviceId);
        }

        $timeoutMinutes = (int) settings('main_settings.default_object_online_timeout');
        if ($timeoutMinutes < 1) $timeoutMinutes = 5;

        $now = Carbon::now();
        $rows = [];

        foreach ($devicesList as $device) {
            $lastLocTime = null;
            $nearby = null;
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

                if ($lat && $lng && ($lat != 0 || $lng != 0)) {
                    $nearby = $this->resolveAddress($lat, $lng);
                }
            }

            if (is_null($lastLocTime) && $lastPosTime && substr($lastPosTime, 0, 4) !== '0000') {
                $lastLocTime = $lastPosTime;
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
                'last_loc_time'     => $lastLocTime,
                'nearby'            => $nearby,
                'latitude'          => $lat,
                'longitude'         => $lng,
            ];
        }

        $limit = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $page   = \Illuminate\Pagination\Paginator::resolveCurrentPage();
        $total  = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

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
                'device_id'    => $deviceId ? (int)$deviceId : null,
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
        $today = \Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d');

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

        $utcFrom = \Formatter::time()->reverse($fromDate . ' 00:00:00');
        $utcTo   = \Formatter::time()->reverse($toDate . ' 23:59:59');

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
                        $localTime = \Formatter::time()->convert($utcTime, 'Y-m-d H:i:s');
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
                        $g['distance'] += (float) $pos->distance;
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
                        'start_time'      => substr($g['start'], 0, 16),
                        'end_time'        => substr($g['end'], 0, 16),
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
