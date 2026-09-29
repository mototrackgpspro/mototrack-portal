<?php

namespace Staff\Http\Controllers;

use Illuminate\Http\Request;
use Staff\VehicleDiagnosis;
use Tobuli\Entities\Device;

/**
 * Sales: search a vehicle, see where it is now and what is wrong with it,
 * so the customer can be told where the problem is.
 */
class LiveController extends BaseController
{
    const LIMIT = 500;

    public function index()
    {
        return view('staff::live.index', [
            'statuses' => VehicleDiagnosis::STATUSES,
        ]);
    }

    /** JSON: current status of the vehicles this user may see (optionally filtered by ?q=). */
    public function data(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $ids = $this->scope->deviceIds();

        $query = Device::with('traccar')->whereIn('devices.id', $ids ?: [0]);

        if ($q !== '') {
            // customer email / phone also matches
            $customerDeviceIds = [];
            $customers = $this->scope->customersQuery()
                ->where(function ($w) use ($q) {
                    $w->where('users.email', 'like', "%{$q}%")->orWhere('users.phone_number', 'like', "%{$q}%");
                })->pluck('users.id')->all();
            if ($customers) {
                $customerDeviceIds = $this->scope->devicesOfCustomers($customers);
            }

            $query->where(function ($w) use ($q, $customerDeviceIds) {
                $w->where('devices.name', 'like', "%{$q}%")
                    ->orWhere('devices.plate_number', 'like', "%{$q}%")
                    ->orWhere('devices.imei', 'like', "%{$q}%")
                    ->orWhere('devices.sim_number', 'like', "%{$q}%");
                if ($customerDeviceIds) {
                    $w->orWhereIn('devices.id', $customerDeviceIds);
                }
            });
        }

        $devices = $query->orderBy('devices.name')->limit(self::LIMIT)->get();
        $owners = $this->scope->ownersOf($devices->pluck('id')->map('intval')->all());

        return response()->json([
            'status'  => 1,
            'items'   => VehicleDiagnosis::build($devices, $owners),
        ]);
    }
}
