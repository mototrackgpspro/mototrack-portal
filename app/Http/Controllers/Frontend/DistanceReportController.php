<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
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

        $devices = [];
        $totals  = [];

        foreach ($items as $device) {
            $dayKm = [];

            if ($device->traccar) {
                $rows = $device->positions()
                    ->where('valid', '>', 0)
                    ->where('time', '>=', $monthStart)
                    ->where('time', '<', $monthEnd)
                    ->selectRaw('DATE_FORMAT(time, "%Y-%m-%d") AS d, SUM(distance) AS km')
                    ->groupBy('d')
                    ->pluck('km', 'd');

                foreach ($rows as $date => $km) {
                    $day = (int) substr($date, 8, 2);

                    $dayKm[$day] = round((float) $km, 2);
                }
            }

            $devices[$device->id] = $dayKm;
            $totals[$device->id]  = round(array_sum($dayKm), 2);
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

        return view('admin::Reports.monthly')->with(compact(
            'devices', 'totals', 'daysCount', 'days', 'month', 'monthStart', 'months', 'items', 'devicesList', 'selectedDevice'
        ));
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

        return view('admin::Reports.hourly')->with(compact(
            'items', 'hourKeys', 'hours', 'totals', 'from', 'to', 'devicesList', 'selectedDevice', 'sumKm', 'devicesCount'
        ));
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

        if ($selectedDevice && $selectedDevice->traccar) {
            $items = $selectedDevice->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $from)
                ->where('time', '<=', $to)
                ->orderBy('time')
                ->paginate($limit);
        } else {
            $items = new LengthAwarePaginator(
                [], 0, $limit, 1,
                ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
            );
        }

        return view('admin::Reports.location')->with(compact(
            'items', 'date', 'fromTime', 'toTime', 'devicesList', 'selectedDevice'
        ));
    }

    public function objects()
    {
        $search  = trim(request('search_phrase', ''));
        $deviceId = request('device_id');
        $date = request('date', date('Y-m-d'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
            $date = date('Y-m-d');

        $devicesList = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number']);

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

                $firstPos = $positions->first();
                $gap = $firstPos->time->timestamp - $from->timestamp;
                if ($gap > 0) {
                    $segments[] = ['status' => 'Off', 'from' => $from, 'to' => $firstPos->time, 'duration' => $gap];
                    $totals['off'] += $gap;
                }

                $prevPos = null;
                foreach ($positions as $pos) {
                    if ($prevPos !== null) {
                        $gap = $pos->time->timestamp - $prevPos->time->timestamp;

                        if ($gap > $threshold) {
                            $segments[] = ['status' => 'Off', 'from' => $prevPos->time, 'to' => $pos->time, 'duration' => $gap];
                            $totals['off'] += $gap;
                        } else {
                            $status = (float) $prevPos->speed > 0 ? 'On' : 'Idle';
                            $segments[] = ['status' => $status, 'from' => $prevPos->time, 'to' => $pos->time, 'duration' => $gap];
                            $totals[strtolower($status)] += $gap;
                        }
                    }
                    $prevPos = $pos;
                }

                $lastPos = $positions->last();
                $gap = $to->timestamp - $lastPos->time->timestamp;
                if ($gap > 0) {
                    $segments[] = ['status' => 'Off', 'from' => $lastPos->time, 'to' => $to, 'duration' => $gap];
                    $totals['off'] += $gap;
                }
            }
        }

        $limit = (int) request('limit', 25);
        if ($limit < 1 || $limit > 1000) $limit = 25;

        $page  = Paginator::resolveCurrentPage();
        $total = count($segments);
        $sliced = array_slice($segments, ($page - 1) * $limit, $limit);

        $items = new LengthAwarePaginator(
            $sliced, $total, $limit, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        foreach ($totals as &$t) {
            $h = (int) floor($t / 3600);
            $m = (int) floor(($t % 3600) / 60);
            $s = (int) ($t % 60);
            $t = sprintf('%02d:%02d:%02d', $h, $m, $s);
        }

        return view('admin::Reports.objects')->with(compact(
            'items', 'devicesList', 'selectedDevice', 'date', 'totals'
        ));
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

        return view('admin::Reports.daily')->with(compact(
            'items', 'month', 'months', 'devicesList', 'selectedDevice'
        ));
    }
}
