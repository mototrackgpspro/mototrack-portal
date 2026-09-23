<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Transformers\ApiV1\CustomerVehicleTransformer;
use Tobuli\Entities\Device;
use Tobuli\Services\FractalSerializers\WithoutDataArraySerializer;
use FractalTransformer;

class VehiclesController extends Controller
{
    public function index()
    {
        $perPage = (int) request()->input('per_page', 20);
        $statusFilter = trim(request()->input('status', ''));

        $query = $this->user
            ->devices()
            ->with(['traccar', 'driver'])
            ->orderBy('devices.name', 'asc');

        $devices = $query->get();

        $summary = [
            'total'     => $devices->count(),
            'online'    => 0,
            'offline'   => 0,
            'suspended' => 0,
        ];

        foreach ($devices as $device) {
            $status = $device->getStatus();

            if (!$device->active) {
                $summary['suspended']++;
            } elseif (in_array($status, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK])) {
                $summary['online']++;
            } else {
                $summary['offline']++;
            }
        }

        $items = FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
            ->collection($devices, CustomerVehicleTransformer::class)
            ->toArray();

        $items = array_map(function ($item, $device) {
            $raw = $device->getStatus();
            $speed = (float) $device->getSpeed();
            $engine = $device->getEngineStatus();
            if (is_null($engine) && $device->traccar) {
                $engineOn  = isset($device->traccar->engine_on_at) ? strtotime($device->traccar->engine_on_at) : 0;
                $engineOff = isset($device->traccar->engine_off_at) ? strtotime($device->traccar->engine_off_at) : 0;
                $engine = $engineOn && $engineOn > $engineOff;
            }

            if (!$device->active) {
                $item['status'] = 'Offline';
            } else {
                switch ($raw) {
                    case Device::STATUS_ONLINE:
                        $item['status'] = $speed > 0 ? 'Moving' : 'Idling';
                        break;
                    case Device::STATUS_ENGINE:
                        $item['status'] = 'Engine On';
                        break;
                    case Device::STATUS_ACK:
                        $item['status'] = $engine ? 'Engine On' : 'Engine Off';
                        break;
                    case Device::STATUS_BLOCKED:
                        $item['status'] = 'Offline';
                        break;
                    default:
                        $item['status'] = 'Offline';
                        break;
                }
            }

            return $item;
        }, $items, $devices->values()->all());

        if ($statusFilter) {
            $items = array_values(array_filter($items, function ($item) use ($statusFilter) {
                return strtolower($item['status']) === strtolower($statusFilter);
            }));
        }

        $total = count($items);
        $page = (int) request()->input('page', 1);
        $paged = array_slice($items, ($page - 1) * $perPage, $perPage);

        return response()->json([
            'status'  => 1,
            'summary' => $summary,
            'pagination' => [
                'total'        => $total,
                'per_page'     => $perPage,
                'current_page' => $page,
                'last_page'    => (int) ceil($total / $perPage),
            ],
            'items'   => $paged,
        ], 200);
    }
}