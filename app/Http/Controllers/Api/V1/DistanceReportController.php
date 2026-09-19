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

        $cursor  = $from->copy()->startOfHour();
        $hourEnd = $to->copy()->startOfHour();

        $hourKeys = [];
        while ($cursor <= $hourEnd) {
            $hourKeys[] = $cursor->format('Y-m-d H:00:00');
            $cursor->addHour();
        }

        $page = Paginator::resolveCurrentPage();

        $perPage = $limit;
        $total   = count($hourKeys);
        $slice   = array_slice($hourKeys, ($page - 1) * $perPage, $perPage);

        $items = new LengthAwarePaginator(
            $slice, $total, $perPage, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $devicesList    = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number']);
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
                $hours[$row->h] = [
                    'km'  => round((float) $row->km, 2),
                    'max' => round((float) $row->mx, 2),
                    'min' => round((float) $row->mn, 2),
                ];
            }
        }

        $sumKm = 0;
        foreach ($hours as $h) $sumKm += $h['km'];

        $sumKm = round($sumKm, 2);

        $devicesCount = $devicesList->count();

        $itemsRows = [];

        foreach ($items as $hourKey) {
            $hourData = isset($hours[$hourKey]) ? $hours[$hourKey] : ['km' => 0, 'max' => 0, 'min' => 0];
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

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number']);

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
                } else {
                    $start = $date->copy()->startOfDay();
                    $end   = $date->copy()->startOfDay();
                    $dur   = 0;
                }

                $rows[] = [
                    'date'       => $date,
                    'km'         => $found ? round((float) $found->km, 2) : 0,
                    'start_time' => $start,
                    'end_time'   => $end,
                    'duration'   => $dur,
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

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number']);

        if ($search) {
            $devicesList = $devicesList->filter(function ($device) use ($search) {
                return str_contains(strtolower($device->name), strtolower($search))
                    || str_contains(strtolower($device->plate_number), strtolower($search));
            });
        }

        $selectedDevice = $deviceId ? $devicesList->where('id', (int)$deviceId)->first() : $devicesList->first();

        $items = null;

        if ($selectedDevice && $selectedDevice->traccar) {
            $items = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->orderBy('time')
                ->paginate($limit);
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
}
