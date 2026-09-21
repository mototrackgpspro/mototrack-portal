<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Tobuli\Entities\Device;

class DashboardController extends Controller
{
    public function index()
    {
        if (!$this->user->perm('reports', 'view')) {
            return redirect()->route('objects.index');
        }

        $devices = $this->user->accessibleDevices()->with('traccar')->get();

        $total = $devices->count();
        $activated = $devices->where('active', true)->count();
        $inactivated = $devices->where('active', false)->count();

        $expired = 0;
        $expiringSoon = 0;
        $online = 0;
        $offline = 0;

        foreach ($devices as $device) {
            if ($device->active) {
                if ($device->isExpired()) {
                    $expired++;
                } elseif ($device->expiration_date && $device->expiration_date !== '0000-00-00' && $device->expiration_date !== '0000-00-00 00:00:00') {
                    $expiresAt = Carbon::parse($device->expiration_date);
                    if ($expiresAt->isFuture() && $expiresAt->diffInDays(Carbon::now()) <= 30) {
                        $expiringSoon++;
                    }
                }

                $status = $device->getStatus();
                if ($status === Device::STATUS_ONLINE || $status === Device::STATUS_ENGINE || $status === Device::STATUS_ACK) {
                    $online++;
                } elseif ($status === Device::STATUS_OFFLINE || $status === Device::STATUS_BLOCKED) {
                    $offline++;
                }
            }
        }

        $recentPositions = [];
        $lastLocations = [];

        foreach ($devices->where('active', true) as $device) {
            if (!$device->traccar) continue;

            $serverTime = $device->traccar->server_time;
            if (!$serverTime || substr($serverTime, 0, 4) === '0000') continue;

            $lat = $device->traccar->lastValidLatitude ?? null;
            $lng = $device->traccar->lastValidLongitude ?? null;
            $nearby = '-';
            if ($lat && $lng && ($lat != 0 || $lng != 0)) {
                try {
                    $geo = \CustomFacades\GeoLocation::byCoordinates($lat, $lng);
                    if ($geo) {
                        $arr = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                        $nearby = isset($arr['address']) && $arr['address'] ? $arr['address'] : '-';
                    }
                } catch (\Exception $e) {}
            }

            $status = $device->getStatus();
            $timeoutMinutes = (int) settings('main_settings.default_object_online_timeout');
            if ($timeoutMinutes < 1) $timeoutMinutes = 5;

            if ($status !== 'online' && $serverTime && substr($serverTime, 0, 4) !== '0000') {
                try {
                    $srvCarbon = Carbon::parse($serverTime);
                    if ($srvCarbon->diffInMinutes(Carbon::now()) <= $timeoutMinutes) {
                        $status = 'online';
                    }
                } catch (\Exception $e) {}
            }

            $lastLocations[] = [
                'device'     => $device->name,
                'plate'      => $device->plate_number ?: '-',
                'status'     => $status,
                'last_time'  => $serverTime,
                'nearby'     => $nearby,
                'speed'      => $device->traccar->speed ?? 0,
            ];

            $recentPositions[] = [
                'device'    => $device->name,
                'plate'     => $device->plate_number ?: '-',
                'last_time' => $serverTime,
                'lat'       => $lat,
                'lng'       => $lng,
                'speed'     => $device->traccar->speed ?? 0,
            ];
        }

        usort($lastLocations, function ($a, $b) {
            return strtotime($b['last_time']) - strtotime($a['last_time']);
        });

        usort($recentPositions, function ($a, $b) {
            return strtotime($b['last_time']) - strtotime($a['last_time']);
        });

        $lastLocations = array_slice($lastLocations, 0, 15);
        $recentPositions = array_slice($recentPositions, 0, 15);

        $dailyData = [];
        $monthStart = Carbon::now()->startOfMonth()->startOfDay();
        $monthEnd   = Carbon::now()->endOfDay();

        foreach ($devices->where('active', true)->take(10) as $device) {
            if (!$device->traccar) continue;

            $positions = $device->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $monthStart)
                ->where('time', '<=', $monthEnd)
                ->selectRaw('DATE(time) AS d, SUM(distance) AS km')
                ->groupBy('d')
                ->orderBy('d')
                ->get();

            foreach ($positions as $pos) {
                $dailyData[$pos->d][] = [
                    'device' => $device->name,
                    'km'     => round((float) $pos->km, 2),
                ];
            }
        }

        $chartLabels = [];
        $chartData   = [];
        $daysInMonth = Carbon::now()->daysInMonth;
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $dateStr = Carbon::now()->startOfMonth()->copy()->day($day)->format('Y-m-d');
            $chartLabels[] = Carbon::now()->startOfMonth()->copy()->day($day)->format('d');
            $totalKm = 0;
            if (isset($dailyData[$dateStr])) {
                foreach ($dailyData[$dateStr] as $entry) {
                    $totalKm += $entry['km'];
                }
            }
            $chartData[] = round($totalKm, 2);
        }

        return view('admin::Reports.dashboard', compact(
            'total', 'activated', 'inactivated', 'expired', 'expiringSoon',
            'online', 'offline', 'lastLocations', 'recentPositions',
            'chartLabels', 'chartData'
        ));
    }
}
