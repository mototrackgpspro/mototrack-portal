<?php

namespace Staff\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Staff\VehicleRows;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceIcon;

/**
 * Regional Head: region vehicles (with SIM number) and a small edit form
 * that can change ONLY the vehicle icon and the plate number.
 */
class VehiclesController extends BaseController
{
    public function index(Request $request)
    {
        $search = trim((string) $request->get('q', ''));
        $payment = (string) $request->get('payment', '');

        $query = $this->scope->devicesQuery()->with(['traccar', 'icon']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('devices.name', 'like', "%{$search}%")
                    ->orWhere('devices.imei', 'like', "%{$search}%")
                    ->orWhere('devices.sim_number', 'like', "%{$search}%")
                    ->orWhere('devices.plate_number', 'like', "%{$search}%");
            });
        }

        if (in_array($payment, ['paid', 'due'], true)) {
            $paid = $this->scope->paidThisMonth($this->scope->deviceIds());
            $payment === 'paid'
                ? $query->whereIn('devices.id', $paid ?: [0])
                : $query->whereNotIn('devices.id', $paid ?: [0]);
        }

        $devices = $query->orderBy('devices.name')->paginate(25)->appends($request->query());
        $vehicles = VehicleRows::build($devices->getCollection(), $this->scope);

        return view('staff::vehicles.index', compact('devices', 'vehicles', 'search', 'payment'));
    }

    public function edit($id)
    {
        $device = $this->findDevice($id);
        if (!$device) {
            return redirect()->route('staff.vehicles.index')->with('error', trans('global.not_found'));
        }

        $icons = DeviceIcon::where('type', '!=', 'arrow')->orderBy('order')->orderBy('id')->get();

        return view('staff::vehicles.edit', compact('device', 'icons'));
    }

    public function update(Request $request, $id)
    {
        $device = $this->findDevice($id);
        if (!$device) {
            return redirect()->route('staff.vehicles.index')->with('error', trans('global.not_found'));
        }

        // only these two fields are read from the request - nothing else can be changed here
        $data = $request->only(['icon_id', 'plate_number']);

        $validator = Validator::make($data, [
            'icon_id'      => 'required|integer|exists:device_icons,id',
            'plate_number' => 'nullable|string|max:50',
        ], [], ['icon_id' => 'icon', 'plate_number' => 'plate number']);

        if ($validator->fails()) {
            return redirect()->route('staff.vehicles.edit', $device->id)->withErrors($validator)->withInput();
        }

        $old = ['icon_id' => $device->icon_id, 'plate_number' => $device->plate_number];

        $device->icon_id = (int) $data['icon_id'];
        $device->plate_number = trim((string) ($data['plate_number'] ?? ''));
        $device->save();

        Log::info('[staff] vehicle updated', [
            'staff_id'  => $this->user->id,
            'device_id' => $device->id,
            'old'       => $old,
            'new'       => ['icon_id' => $device->icon_id, 'plate_number' => $device->plate_number],
        ]);

        return redirect()->route('staff.vehicles.index')->with('success', 'Vehicle "' . e($device->name) . '" updated.');
    }

    private function findDevice($id): ?Device
    {
        if (!$this->scope->canSeeDevice($id)) {
            return null;
        }

        return Device::find($id);
    }
}
