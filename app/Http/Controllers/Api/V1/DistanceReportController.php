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
        $deviceId = request('device_id');
        $limit   = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        $monthStart = Carbon::parse($month . '-01')->startOfMonth()->startOfDay();
        $monthEnd   = $monthStart->copy()->addMonth();

        $query = $this->user->accessibleDevices()->with('traccar');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('devices.name', 'LIKE', "%{$search}%")
                    ->orWhere('devices.plate_number', 'LIKE', "%{$search}%");
            });
        }

        if ($deviceId) {
            $query->whereKey($deviceId);
        }

        $items = $query->paginate($limit);

        $rows = [];

        foreach ($items as $device) {
            $dayKm = [];

            if ($device->traccar) {
                $dayRows = $device->positions()
                    ->where('valid', '>', 0)
                    ->where('time', '>=', $monthStart)
                    ->where('time', '<', $monthEnd)
                    ->selectRaw('DATE_FORMAT(time, "%Y-%m-%d") AS d, SUM(distance) AS km')
                    ->groupBy('d')
                    ->pluck('km', 'd');

                foreach ($dayRows as $date => $km) {
                    $day = (int) substr($date, 8, 2);

                    $dayKm[$day] = round((float) $km, 2);
                }
            }

            $rowDays = [];
            for ($day = 1; $day <= $monthStart->daysInMonth; $day++) {
                $rowDays[$day] = $dayKm[$day] ?? 0;
            }

            $rows[] = [
                'device_id'    => (int)$device->id,
                'name'         => $device->name,
                'plate_number' => $device->plate_number,
                'days'         => $rowDays,
                'total'        => round(array_sum($dayKm), 2),
            ];
        }

        $daysCount = $monthStart->daysInMonth;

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

        $devicesList    = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number']);
        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : null;

        return response()->json([
            'status' => 1,
            'month'  => $month,
            'days'   => $days,
            'months' => $months,
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $rows,
        ]);
    }

    public function hourly()
    {
        $search  = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $limit   = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        $from = request('date_from', date('Y-m-d') . ' 00:00');
        $to   = request('date_to', date('Y-m-d') . ' 23:59');

        $from = Carbon::parse($from);
        $to   = Carbon::parse($to);

        if ($to < $from) {
            $tmp  = $from;
            $from = $to;
            $to   = $tmp;
        }

        $devicesList    = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'traccar_device_id']);
        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $hours  = [];
        $totals = ['distance' => 0, 'max' => 0, 'min' => 0];

        if ($selectedDevice && $selectedDevice->traccar) {
            $rows = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->selectRaw('DATE_FORMAT(time, "%Y-%m-%d %H:00:00") AS h, SUM(distance) AS km, MAX(speed) AS mx, MIN(speed) AS mn')
                ->groupBy('h')
                ->orderBy('h')
                ->get();

            foreach ($rows as $row) {
                $mx = round((float) $row->mx, 2);
                $mn = round((float) $row->mn, 2);
                if ($mx == 0 && $mn == 0) continue;
                $hours[$row->h] = [
                    'km'  => round((float) $row->km, 2),
                    'max' => $mx,
                    'min' => $mn,
                ];
            }
        }

        $cursor  = $from->copy()->startOfHour();
        $hourEnd = $to->copy()->startOfHour();

        $hourKeys = [];
        while ($cursor <= $hourEnd) {
            $hourKeys[] = $cursor->format('Y-m-d H:00:00');
            $cursor->addHour();
        }

        $hourKeys = array_values(array_filter($hourKeys, function ($k) use ($hours) {
            return isset($hours[$k]);
        }));

        $page = Paginator::resolveCurrentPage();

        $perPage = $limit;
        $total   = count($hourKeys);
        $slice   = array_slice($hourKeys, ($page - 1) * $perPage, $perPage);

        $items = new LengthAwarePaginator(
            $slice, $total, $perPage, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $sumKm = 0;
        foreach ($hours as $h) $sumKm += $h['km'];

        $sumKm = round($sumKm, 2);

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
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $itemsRows,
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

        return response()->json([
            'status' => 1,
            'month'  => $month,
            'months' => $months,
            'devices_list'    => $this->formatDevicesList($devicesList),
            'selected_device' => $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'      => $this->paginationMeta($items),
            'items'           => $itemsRows,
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
        $deviceId = request('device_id');
        $date     = request('date', date('Y-m-d'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
            $date = date('Y-m-d');

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'traccar_device_id']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $segments = [];
        $totals   = ['off' => 0, 'on' => 0, 'idle' => 0];

        if ($selectedDevice && $selectedDevice->traccar) {
            $from = Carbon::parse($date)->startOfDay();
            $to   = Carbon::parse($date)->endOfDay();

            $positions = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->orderBy('time')
                ->get(['time', 'speed']);

            if ($positions->count() > 0) {
                $threshold = 300;

                $firstPos     = $positions->first();
                $firstPosTime = Carbon::parse($firstPos->time);
                $gap = $firstPosTime->timestamp - $from->timestamp;
                if ($gap > 0) {
                    $segments[] = ['status' => 'Off', 'from' => $from, 'to' => $firstPosTime, 'duration' => $gap];
                    $totals['off'] += $gap;
                }

                $prevPos = null;
                foreach ($positions as $pos) {
                    if ($prevPos !== null) {
                        $prevTime = Carbon::parse($prevPos->time);
                        $curTime  = Carbon::parse($pos->time);
                        $gap = $curTime->timestamp - $prevTime->timestamp;

                        if ($gap > $threshold) {
                            $segments[] = ['status' => 'Off', 'from' => $prevTime, 'to' => $curTime, 'duration' => $gap];
                            $totals['off'] += $gap;
                        } else {
                            $status = (float) $prevPos->speed > 0 ? 'On' : 'Idle';
                            $segments[] = ['status' => $status, 'from' => $prevTime, 'to' => $curTime, 'duration' => $gap];
                            $totals[strtolower($status)] += $gap;
                        }
                    }
                    $prevPos = $pos;
                }

                $lastPosTime = Carbon::parse($positions->last()->time);
                $gap = $to->timestamp - $lastPosTime->timestamp;
                if ($gap > 0) {
                    $segments[] = ['status' => 'Off', 'from' => $lastPosTime, 'to' => $to, 'duration' => $gap];
                    $totals['off'] += $gap;
                }
            }
        }

        $segments = array_values(array_filter($segments, fn($s) => $s['duration'] > 60));

        $statusFilter = trim(request()->input('status', ''));
        if ($statusFilter && in_array(strtolower($statusFilter), ['on', 'off', 'idle'])) {
            $segments = array_values(array_filter($segments, fn($s) => strtolower($s['status']) === strtolower($statusFilter)));
        }

        $limit = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $page   = Paginator::resolveCurrentPage();
        $total  = count($segments);
        $sliced = array_slice($segments, ($page - 1) * $limit, $limit);

        $items = new \Illuminate\Pagination\LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $itemsRows = $items->getCollection()->map(function ($seg) {
            return [
                'status'   => $seg['status'],
                'from'     => $seg['from']->format('d M Y H:i:s'),
                'to'       => $seg['to']->format('d M Y H:i:s'),
                'duration' => sprintf('%02d:%02d:%02d',
                    (int) floor($seg['duration'] / 3600),
                    (int) floor(($seg['duration'] % 3600) / 60),
                    (int) ($seg['duration'] % 60)
                ),
            ];
        })->values()->all();

        foreach ($totals as &$t) {
            $h = (int) floor($t / 3600);
            $m = (int) floor(($t % 3600) / 60);
            $s = (int) ($t % 60);
            $t = sprintf('%02d:%02d:%02d', $h, $m, $s);
        }

        return response()->json([
            'status'         => 1,
            'date'           => $date,
            'totals'         => $totals,
            'devices_list'   => $this->formatDevicesList($devicesList),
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

        if ($selectedDevice && $selectedDevice->traccar) {
            $positions = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->selectRaw('MAX(speed) AS mx, AVG(speed) AS av, MIN(speed) AS mn, DATE_FORMAT(time, "%H:%i") AS t')
                ->groupBy('t')
                ->orderByRaw('MIN(time)')
                ->get();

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
        ]);
    }

    public function trip()
    {
        $search   = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $date     = request('date', date('Y-m-d'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
            $date = date('Y-m-d');

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'traccar_device_id']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $rows = [];

        if ($selectedDevice && $selectedDevice->traccar) {
            $from = Carbon::parse($date)->startOfDay();
            $to   = Carbon::parse($date)->endOfDay();

            $positions = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->orderBy('time')
                ->get(['time', 'speed', 'latitude', 'longitude']);

            if ($positions->count() > 0) {
                $rows = $this->buildTrips($positions);
            }
        }

        $limit  = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $page   = Paginator::resolveCurrentPage();
        $total  = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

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
            ];
        })->values()->all();

        return response()->json([
            'status'         => 1,
            'date'           => $date,
            'devices_list'   => $this->formatDevicesList($devicesList),
            'selected_device'=> $selectedDevice ? $this->formatSelectedDevice($selectedDevice) : null,
            'pagination'     => $this->paginationMeta($items),
            'items'          => $itemsRows,
        ]);
    }

    private function buildTrips($positions)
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
                    $trip = $this->finalizeTrip($tripStart, $tripPositions);
                    if ($trip) $rows[] = $trip;
                }
                $tripStart = null;
                $tripPositions = [];
            }
        }

        if ($tripStart !== null) {
            $trip = $this->finalizeTrip($tripStart, $tripPositions);
            if ($trip) $rows[] = $trip;
        }

        return $rows;
    }

    private function finalizeTrip($tripStart, $positions)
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
        $fromLoc = $this->resolveAddress($positions[0]->latitude, $positions[0]->longitude);
        $toLoc   = $this->resolveAddress($positions[count($positions) - 1]->latitude, $positions[count($positions) - 1]->longitude);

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

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        if ($deviceId) {
            $devicesList = $devicesList->where('id', (int)$deviceId);
        }

        $gapThreshold = 300;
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
            ];

            if ($device->traccar) {
                $positions = $device->positions()
                    ->where('valid', '>', 0)
                    ->where('time', '>=', $from)
                    ->where('time', '<=', $to)
                    ->orderBy('time')
                    ->get(['time', 'speed', 'latitude', 'longitude']);

                if ($positions->count() > 0) {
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
                                $trip = $this->finalizeTrip($tripStart, $tripPositions);
                                if ($trip) $trips[] = $trip;
                                $tripStart = null;
                                $tripPositions = [];
                            }
                        }
                    }

                    if ($tripStart !== null) {
                        $trip = $this->finalizeTrip($tripStart, $tripPositions);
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

                        $tdH = (int) floor($totalDuration / 3600);
                        $tdM = (int) floor(($totalDuration % 3600) / 60);
                        $tdS = (int) ($totalDuration % 60);

                        $row['start_time']   = $firstTrip['start_time'];
                        $row['end_time']     = $lastTrip['end_time'];
                        $row['duration']     = sprintf('%02d:%02d:%02d', $tdH, $tdM, $tdS);
                        $row['distance']     = round($totalDist, 2);
                        $row['trips']        = count($trips);
                        $row['trip_duration'] = round($totalDuration / 3600, 2);
                        $row['earliest_landmark'] = $firstTrip['from'];
                        $row['latest_landmark']   = $lastTrip['to'];
                    }
                }
            }

            $rows[] = $row;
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
            'message'  => 'Vehicle Activity Report',
            'response' => [
                'data'         => $items->items(),
                'pagination'   => $this->paginationMeta($items),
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
        $month = request('month', date('Y-m'));

        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        } else {
            list($year, $number) = explode('-', $month);
            if ((int)$number < 1 || (int)$number > 12) {
                $month = date('Y-m');
            }
        }

        $search   = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $limit    = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $devicesList = $this->user->accessibleDevices()->with('traccar')->get(['id', 'name', 'plate_number', 'traccar_device_id']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $rows = [];

        if ($selectedDevice && $selectedDevice->traccar) {
            $monthStart = Carbon::parse($month . '-01')->startOfMonth()->startOfDay();
            $monthEnd   = $monthStart->copy()->addMonth();

            $dailyData = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $monthStart)
                ->where('time', '<', $monthEnd)
                ->selectRaw('
                    DATE(time) AS d,
                    MIN(time) AS start_time,
                    MAX(time) AS end_time,
                    MAX(speed) AS max_speed,
                    SUM(distance) AS gps_distance
                ')
                ->groupByRaw('DATE(time)')
                ->orderByRaw('DATE(time)')
                ->get();

            $daysInMonth = $monthStart->daysInMonth;

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date    = $monthStart->copy()->day($day);
                $dateStr = $date->format('Y-m-d');
                $found   = $dailyData->firstWhere('d', $dateStr);

                $dayStart = $date->copy()->startOfDay();
                $dayEnd   = $date->copy()->endOfDay();

                $firstPos = $selectedDevice->positions()
                    ->where('valid', '>', 0)
                    ->where('time', '>=', $dayStart)
                    ->where('time', '<=', $dayEnd)
                    ->orderBy('time')
                    ->first(['time', 'latitude', 'longitude', 'other']);

                $lastPos = $selectedDevice->positions()
                    ->where('valid', '>', 0)
                    ->where('time', '>=', $dayStart)
                    ->where('time', '<=', $dayEnd)
                    ->orderByDesc('time')
                    ->first(['time', 'latitude', 'longitude', 'other']);

                if ($found && (float)$found->gps_distance > 0) {
                    $startLandmark = '-';
                    $endLandmark   = '-';
                    if ($firstPos && $firstPos->latitude && $firstPos->longitude) {
                        $startLandmark = $this->resolveAddress($firstPos->latitude, $firstPos->longitude);
                    }
                    if ($lastPos && $lastPos->latitude && $lastPos->longitude) {
                        $endLandmark = $this->resolveAddress($lastPos->latitude, $lastPos->longitude);
                    }

                    $systemDistance = 0;
                    if ($firstPos && $lastPos) {
                        $firstKm = (float) data_get($firstPos, 'parameters.totaldistance', 0) / 1000;
                        $lastKm  = (float) data_get($lastPos, 'parameters.totaldistance', 0) / 1000;
                        if ($lastKm > $firstKm) {
                            $systemDistance = round($lastKm - $firstKm, 2);
                        }
                    }

                    $rows[] = [
                        'bst_id'          => $selectedDevice->name,
                        'vrn'             => $selectedDevice->plate_number ?: '-',
                        'vehicle_name'    => $selectedDevice->name,
                        'date'            => $date->format('Y-m-d'),
                        'start_time'      => $firstPos ? Carbon::parse($firstPos->time)->format('Y-m-d H:i') : '-',
                        'end_time'        => $lastPos ? Carbon::parse($lastPos->time)->format('Y-m-d H:i') : '-',
                        'max_speed'       => round((float)$found->max_speed, 0),
                        'distance'        => round((float)$found->gps_distance, 2),
                        'start_landmark'  => $startLandmark,
                        'end_landmark'    => $endLandmark,
                        'system_distance' => $systemDistance,
                    ];
                } else {
                    $rows[] = [
                        'bst_id'          => $selectedDevice->name,
                        'vrn'             => $selectedDevice->plate_number ?: '-',
                        'vehicle_name'    => $selectedDevice->name,
                        'date'            => $date->format('Y-m-d'),
                        'start_time'      => '-',
                        'end_time'        => '-',
                        'max_speed'       => 0,
                        'distance'        => 0,
                        'start_landmark'  => '-',
                        'end_landmark'    => '-',
                        'system_distance' => 0,
                    ];
                }
            }
        }

        $page   = Paginator::resolveCurrentPage();
        $total  = count($rows);
        $sliced = array_slice($rows, ($page - 1) * $limit, $limit);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        return response()->json([
            'success'  => true,
            'message'  => 'Movement Summary Report',
            'response' => [
                'data'    => $items->items(),
                'pagination' => $this->paginationMeta($items),
                'filters' => [
                    'search'    => $search ?: null,
                    'device_id' => $deviceId ? (int)$deviceId : null,
                    'month'     => $month,
                ],
            ],
        ]);
    }
}
