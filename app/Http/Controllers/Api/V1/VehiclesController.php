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
        $devices = $this->user
            ->devices()
            ->with(['traccar', 'driver'])
            ->orderBy('devices.name', 'asc')
            ->get();

        $summary = [
            'total'     => $devices->count(),
            'online'    => 0,
            'offline'   => 0,
            'suspended' => 0,
        ];

        foreach ($devices as $device) {
            if (!$device->active) {
                $summary['suspended']++;
            } elseif ($device->getStatus() === Device::STATUS_ONLINE) {
                $summary['online']++;
            } else {
                $summary['offline']++;
            }
        }

        return response()->json([
            'status'  => 1,
            'summary' => $summary,
            'items'   => FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
                ->collection($devices, CustomerVehicleTransformer::class)
                ->toArray(),
        ], 200);
    }
}