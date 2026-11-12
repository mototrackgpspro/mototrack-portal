<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\V1\VehiclesController;
use Illuminate\Support\Facades\Auth;
use Tobuli\Entities\Device;

class DeviceStatusController extends Controller
{
    public function appStatus()
    {
        $user = Auth::user();

        $devices = $user->devices()->with(['traccar', 'sensors'])->get(); // sensors: read by the status check (was one query per vehicle)

        $total = $devices->count();
        $online = 0;
        $offline = 0;
        $suspended = 0;

        // same rules as the /api/vehicles summary
        $labels = [];

        foreach ($devices as $device) {
            $raw = $device->getStatus();

            // disabled or expired: same as the /api/vehicles summary (an expired vehicle was counted as offline here)
            if (!$device->active || $device->isExpired()) {
                $suspended++;
            } elseif (in_array($raw, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK])) {
                $online++;
            } else {
                $offline++;
            }

            $labels[$device->id] = $this->statusLabel($device, $raw);
        }

        // moving / stopped use the same labels as the Vehicle List (/api/vehicles):
        // moving  = "Moving"
        // stopped = online but not moving ("Idling" + "Engine Off")
        $moving  = 0;
        $stopped = 0;

        foreach ($labels as $label) {
            if ($label === VehiclesController::STATUS_MOVING) {
                $moving++;
            } elseif (in_array($label, [VehiclesController::STATUS_IDLING, VehiclesController::STATUS_ENGINE_OFF], true)) {
                $stopped++;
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
            ->map(function ($device) use ($labels) {
                return [
                    'device_id'       => (int) $device->id,
                    'vehicle_name'    => $device->name,
                    'vehicle_number'  => $device->plate_number ?? $device->imei,
                    'status'          => $labels[$device->id],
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
                'total_moving'     => $moving,
                'total_stopped'    => $stopped,
                'total_offline'    => $offline,
                'total_suspended'  => $suspended,
            ],
            'recent_vehicles' => $recentVehicles,
        ]);
    }

    /**
     * Same status labels as /api/vehicles (V1\VehiclesController):
     * Moving, Idling, Engine Off, Offline, Suspended
     */
    protected function statusLabel(Device $device, $raw)
    {
        if (!$device->active || $device->isExpired())
            return VehiclesController::STATUS_SUSPENDED;

        if (!in_array($raw, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK]))
            return VehiclesController::STATUS_OFFLINE;

        $speed = (float) $device->getSpeed();

        if ($speed >= (float) $device->min_moving_speed && $speed > 0)
            return VehiclesController::STATUS_MOVING;

        return $this->isEngineOn($device) ? VehiclesController::STATUS_IDLING : VehiclesController::STATUS_ENGINE_OFF;
    }

    protected function isEngineOn(Device $device)
    {
        $engine = $device->getEngineStatus();

        if (!is_null($engine))
            return (bool) $engine;

        if ($device->traccar) {
            $engineOn  = !empty($device->traccar->engine_on_at) ? strtotime($device->traccar->engine_on_at) : 0;
            $engineOff = !empty($device->traccar->engine_off_at) ? strtotime($device->traccar->engine_off_at) : 0;

            return $engineOn && $engineOn > $engineOff;
        }

        return false;
    }
}
