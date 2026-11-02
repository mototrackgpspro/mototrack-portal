<?php

namespace App\ErpApi\Http;

use App\ErpApi\Support\ErpApiException;
use App\ErpApi\Support\ErpTime;
use Illuminate\Http\Request;
use Tobuli\Entities\Device;

/**
 * GET /erp-api/v1/devices
 * PUT /erp-api/v1/devices/{imei}   { "plate_number": "...", "device_name": "..." }
 */
class DeviceController extends BaseController
{
    public function index(Request $request)
    {
        $items = $this->devices($request)->orderBy('devices.name')->get()
            ->map(function (Device $d) {
                return $this->present($d);
            })->values();

        return response()->json(['count' => $items->count(), 'items' => $items]);
    }

    public function update(Request $request, $imei)
    {
        $device = $this->findDevice($request, $imei);

        $data = [];

        if ($request->has('plate_number')) {
            $data['plate_number'] = $this->text($request->input('plate_number'), 'plate_number');
        }
        if ($request->has('device_name')) {
            $name = $this->text($request->input('device_name'), 'device_name');
            if ($name === '') {
                throw new ErpApiException('INVALID_PARAMETER', 'device_name cannot be empty.', 422);
            }
            $data['device_name'] = $name;
        }

        if (!$data) {
            throw new ErpApiException('INVALID_PARAMETER', 'Send plate_number and / or device_name.', 422);
        }

        if (array_key_exists('plate_number', $data)) {
            $device->plate_number = $data['plate_number'];
        }
        if (array_key_exists('device_name', $data)) {
            $device->name = $data['device_name'];
        }

        $device->save();

        return response()->json($this->present($device->fresh('traccar')));
    }

    private function text($value, string $field): string
    {
        if (!is_scalar($value)) {
            throw new ErpApiException('INVALID_PARAMETER', "{$field} must be text.", 422);
        }

        $value = trim((string)$value);

        if (mb_strlen($value) > 100) {
            throw new ErpApiException('INVALID_PARAMETER', "{$field} can be at most 100 characters.", 422);
        }

        return $value;
    }

    private function present(Device $d): array
    {
        $expires = $d->expiration_date;

        return [
            'imei'         => $d->imei,
            'plate_number' => $d->plate_number,
            'device_name'  => $d->name,
            'model'        => $d->device_model,
            'sim_number'   => $d->sim_number,
            'activated_at' => ErpTime::out($d->installation_date ?: $d->created_at),
            'expires_at'   => ErpTime::out($expires),
            'enabled'      => (bool)$d->active,
        ];
    }
}
