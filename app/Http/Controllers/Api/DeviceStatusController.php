<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Tobuli\Entities\Device;

class DeviceStatusController extends Controller
{
    public function appStatus()
    {
        $user = Auth::user();

        $devices = $user->devices()->with(['traccar'])->get();

        $total = $devices->count();
        $online = 0;
        $offline = 0;

        foreach ($devices as $device) {
            if ($device->getStatus() === Device::STATUS_OFFLINE) {
                $offline++;
            } else {
                $online++;
            }
        }

        $twelveHoursAgo = now()->subHours(12)->timestamp;

        $recentVehicles = $devices
            ->filter(function ($device) use ($twelveHoursAgo) {
                $movedAt = $device->traccar->moved_at ?? null;
                return $movedAt && strtotime($movedAt) >= $twelveHoursAgo;
            })
            ->sortByDesc(function ($device) {
                return strtotime($device->traccar->moved_at);
            })
            ->take(10)
            ->map(function ($device) {
                return [
                    'vehicle_name'    => $device->name,
                    'vehicle_number'  => $device->plate_number ?? $device->imei,
                    'status'          => $device->getStatus(),
                    'last_stop_time'  => $device->traccar->moved_at ?? null,
                    'speed_kmh'       => $device->getSpeed(),
                ];
            })
            ->values();

        return response()->json([
            'status'          => 1,
            'summary' => [
                'total_vehicles'   => $total,
                'total_online'     => $online,
                'total_offline'    => $offline,
            ],
            'recent_vehicles' => $recentVehicles,
        ]);
    }
}
