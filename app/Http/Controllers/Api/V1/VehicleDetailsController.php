<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Transformers\ApiV1\VehicleDetailsTransformer;
use Tobuli\Entities\Device;
use Tobuli\Services\DeviceGeofenceMapService;
use Tobuli\Services\FractalSerializers\WithoutDataArraySerializer;
use FractalTransformer;

class VehicleDetailsController extends Controller
{
    use CachesApiJson;

    public function index()
    {
        // MotoTrack: never cached - the vehicle's status is read live on each call
        return $this->buildIndex();
    }

    protected function buildIndex()
    {
        $deviceId = request()->input('device_id') ?: request()->input('vehicle_id');

        if (empty($deviceId) || !is_numeric($deviceId)) {
            return response()->json([
                'status' => 0,
                'errors' => ['device_id' => trans('validation.required', ['attribute' => 'device_id'])],
            ], 422);
        }

        $device = $this->user->apiDevices()->find($deviceId);

        if (!$device) {
            return response()->json([
                'status'  => 0,
                'message' => trans('global.not_found'),
            ], 404);
        }

        $item = FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
            ->item($device, VehicleDetailsTransformer::class)
            ->toArray();

        // geofences linked to this device (via alerts or geofences.device_id), for drawing on the map
        $item['geofences'] = (new DeviceGeofenceMapService($this->user))->forDevice((int) $device->id);

        // MotoTrack: the device's SIM number and IMEI are for staff only (Admin, Supervisor, National, Reseller,
        // Operator, Regional Head). Customers and normal users never receive them.
        if (!($this->user->isAdmin() || $this->user->isManager() || (int) $this->user->group_id === 7)) {
            unset($item['sim_number'], $item['imei']);
        }

        // MotoTrack: the vehicle's customer (name and phone), shown on the app's vehicle details page
        $item['customer'] = $this->customerOf($device);

        return response()->json([
            'status' => 1,
            'item'   => $item,
        ], 200);
    }

    /**
     * The customer the vehicle belongs to: the normal user (group 2) it is assigned to (the oldest account when there
     * are several), else the first account that has it. Null when no account has it.
     * @return array|null { name, phone }
     */
    protected function customerOf(Device $device)
    {
        $users = \Tobuli\Entities\User::whereIn('id', function ($query) use ($device) {
                $query->select('user_id')->from('user_device_pivot')->where('device_id', $device->id);
            })
            ->with('client:id,first_name,last_name')
            ->orderBy('id')
            ->get(['id', 'email', 'phone_number', 'group_id', 'client_id']);

        $customer = $users->firstWhere('group_id', 2) ?: $users->first();

        if (!$customer) {
            return null;
        }

        $name = $customer->getFullName();
        $phone = trim((string) $customer->phone_number);

        return [
            'name'  => $name !== '' ? $name : null,
            'phone' => $phone !== '' ? $phone : null,
        ];
    }
}
