<?php

namespace Staff\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Staff\VehicleRows;
use Tobuli\Entities\Device;
use Tobuli\Entities\User;

class CustomersController extends BaseController
{
    /** Customers of the region (Sales: only due customers). */
    public function index(Request $request)
    {
        $search = trim((string) $request->get('q', ''));

        $query = $this->scope->customersQuery()->with(['region', 'subRegion']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('users.email', 'like', "%{$search}%")
                    ->orWhere('users.phone_number', 'like', "%{$search}%");
            });
        }

        $customers = $query->orderBy('users.email')->paginate(25)->appends($request->query());

        $ids = $customers->pluck('id')->all();

        // vehicle counts per customer (only vehicles this staff user may see)
        $visible = $this->scope->deviceIds();
        $pivot = $ids ? DB::table('user_device_pivot')
            ->whereIn('user_id', $ids)
            ->whereIn('device_id', $visible ?: [0])
            ->get(['user_id', 'device_id']) : collect();

        $due = array_flip($this->scope->dueDeviceIds($pivot->pluck('device_id')->unique()->map('intval')->all()));

        $counts = [];
        foreach ($pivot as $row) {
            $counts[$row->user_id]['vehicles'] = ($counts[$row->user_id]['vehicles'] ?? 0) + 1;
            if (isset($due[(int) $row->device_id])) {
                $counts[$row->user_id]['due'] = ($counts[$row->user_id]['due'] ?? 0) + 1;
            }
        }

        $lastPaid = $ids ? DB::table('orders')
            ->join('user_device_pivot', 'user_device_pivot.device_id', '=', 'orders.entity_id')
            ->where('orders.entity_type', 'device')
            ->whereNotNull('orders.paid_at')
            ->whereIn('user_device_pivot.user_id', $ids)
            ->groupBy('user_device_pivot.user_id')
            ->selectRaw('user_device_pivot.user_id, MAX(orders.paid_at) as last_paid')
            ->pluck('last_paid', 'user_id') : collect();

        return view('staff::customers.index', compact('customers', 'counts', 'lastPaid', 'search'));
    }

    /** One customer: profile, vehicles and (Regional Head) payment history. */
    public function show($id)
    {
        if (!$this->scope->canSeeCustomer($id)) {
            return redirect()->route('staff.customers.index')->with('error', trans('global.not_found'));
        }

        $customer = User::with(['region', 'subRegion'])->findOrFail($id);

        $deviceIds = array_values(array_intersect(
            $this->scope->devicesOfCustomers([(int) $id]),
            $this->scope->deviceIds()
        ));

        $devices = Device::with(['traccar', 'icon'])->whereIn('id', $deviceIds ?: [0])->orderBy('name')->get();
        $vehicles = VehicleRows::build($devices, $this->scope);

        $payments = collect();
        if (\Staff\Roles::isRegionalHead($this->user)) {
            $payments = PaymentsController::paymentsQuery($deviceIds)->limit(100)->get();
        }

        return view('staff::customers.show', compact('customer', 'vehicles', 'payments'));
    }
}
