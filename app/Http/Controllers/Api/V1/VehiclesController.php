<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Transformers\ApiV1\CustomerVehicleTransformer;
use Tobuli\Entities\Device;
use Tobuli\Services\DeviceGeofenceMapService;
use Tobuli\Services\FractalSerializers\WithoutDataArraySerializer;
use FractalTransformer;

class VehiclesController extends Controller
{
    /**
     * Vehicle status labels returned in `items[].status`:
     *   Moving      - connected and speed >= device "min moving speed"
     *   Idling      - connected, engine ON, not moving
     *   Engine Off  - connected, engine OFF (or unknown), not moving
     *   Offline     - no data within the online timeout, expired, or blocked
     *   Suspended   - device disabled (matches summary.suspended)
     */
    const STATUS_MOVING     = 'Moving';
    const STATUS_IDLING     = 'Idling';
    const STATUS_ENGINE_OFF = 'Engine Off';
    const STATUS_OFFLINE    = 'Offline';
    const STATUS_SUSPENDED  = 'Suspended';

    public function index()
    {
        $perPage = (int) request()->input('per_page', 20);
        $perPage = max(1, min($perPage ?: 20, 500));

        $page = max(1, (int) request()->input('page', 1));

        $statusFilter = strtolower(trim(request()->input('status', '')));

        // older app builds used "Engine On" for an idling vehicle
        if ($statusFilter === 'engine on') {
            $statusFilter = strtolower(self::STATUS_IDLING);
        }

        $devices = $this->user
            ->devices()
            ->with(['traccar', 'driver', 'deviceType', 'sensors'])
            ->orderBy('devices.name', 'asc')
            ->get();

        $summary = [
            'total'     => $devices->count(),
            'online'    => 0,
            'offline'   => 0,
            'suspended' => 0,
        ];

        // status is calculated once per device and used for both the summary and the item
        $labels = [];

        foreach ($devices as $device) {
            $raw = $device->getStatus();

            if (!$device->active) {
                $summary['suspended']++;
            } elseif (in_array($raw, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK])) {
                $summary['online']++;
            } else {
                $summary['offline']++;
            }

            $labels[$device->id] = $this->statusLabel($device, $raw);
        }

        // optional search by vehicle name or IMEI (partial, case-insensitive);
        // applied after the summary so "summary" still covers all vehicles
        $search = trim((string) request()->input('search', ''));

        if ($search !== '') {
            $needle = mb_strtolower($search);

            $devices = $devices->filter(function ($device) use ($needle) {
                return mb_strpos(mb_strtolower((string) $device->name), $needle) !== false
                    || mb_strpos(mb_strtolower((string) $device->imei), $needle) !== false;
            })->values();
        }

        $items = FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
            ->collection($devices, CustomerVehicleTransformer::class)
            ->toArray();

        // geofences linked to each device (via alerts or geofences.device_id), for drawing on the map
        $geofences = (new DeviceGeofenceMapService($this->user))
            ->forDevices($devices->pluck('id')->all());

        $items = array_map(function ($item, $device) use ($labels, $geofences) {
            $item['status'] = $labels[$device->id];
            $item['geofences'] = $geofences[$device->id] ?? [];

            return $item;
        }, $items, $devices->values()->all());

        if ($statusFilter !== '') {
            $items = array_values(array_filter($items, function ($item) use ($statusFilter) {
                return strtolower($item['status']) === $statusFilter;
            }));
        }

        $total = count($items);
        $paged = array_slice($items, ($page - 1) * $perPage, $perPage);

        return response()->json([
            'status'  => 1,
            'summary' => $summary,
            'pagination' => [
                'total'        => $total,
                'per_page'     => $perPage,
                'current_page' => $page,
                'last_page'    => max(1, (int) ceil($total / $perPage)),
            ],
            'items'   => $paged,
        ], 200);
    }

    protected function statusLabel(Device $device, $raw)
    {
        if (!$device->active)
            return self::STATUS_SUSPENDED;

        // offline, expired or blocked (same as summary.offline)
        if (!in_array($raw, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK]))
            return self::STATUS_OFFLINE;

        $speed = (float) $device->getSpeed();

        if ($speed >= (float) $device->min_moving_speed && $speed > 0)
            return self::STATUS_MOVING;

        return $this->isEngineOn($device) ? self::STATUS_IDLING : self::STATUS_ENGINE_OFF;
    }

    protected function isEngineOn(Device $device)
    {
        $engine = $device->getEngineStatus();

        if (!is_null($engine))
            return (bool) $engine;

        // no engine detection configured: fall back to the last engine timestamps
        if ($device->traccar) {
            $engineOn  = !empty($device->traccar->engine_on_at) ? strtotime($device->traccar->engine_on_at) : 0;
            $engineOff = !empty($device->traccar->engine_off_at) ? strtotime($device->traccar->engine_off_at) : 0;

            return $engineOn && $engineOn > $engineOff;
        }

        return false;
    }
}
