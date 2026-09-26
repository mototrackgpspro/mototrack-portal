<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Transformers\ApiV1\VehicleDetailsTransformer;
use Tobuli\Entities\Device;
use Tobuli\Services\FractalSerializers\WithoutDataArraySerializer;
use FractalTransformer;

class VehicleDetailsController extends Controller
{
    public function index()
    {
        $deviceId = request()->input('device_id') ?: request()->input('vehicle_id');

        if (empty($deviceId) || !is_numeric($deviceId)) {
            return response()->json([
                'status' => 0,
                'errors' => ['device_id' => trans('validation.required', ['attribute' => 'device_id'])],
            ], 422);
        }

        $device = $this->user->devices()->find($deviceId);

        if (!$device) {
            return response()->json([
                'status'  => 0,
                'message' => trans('global.not_found'),
            ], 404);
        }

        return response()->json([
            'status' => 1,
            'item'   => FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
                ->item($device, VehicleDetailsTransformer::class)
                ->toArray(),
        ], 200);
    }
}
