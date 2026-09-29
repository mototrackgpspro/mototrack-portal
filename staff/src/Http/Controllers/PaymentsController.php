<?php

namespace Staff\Http\Controllers;

use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Staff\Roles;
use Staff\VehicleRows;
use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Order;
use Tobuli\Entities\User;
use Tobuli\Helpers\Payments\Gateways\DgepayGateway;

/**
 * Payments for staff users.
 *  - index:    Regional Head - payment history of the region's vehicles.
 *  - create / checkout: Regional Head and Sales - take an ONLINE payment for a customer's
 *    vehicles through DGePay (no cash / manual payments). The orders are created for the
 *    customer, so the DGePay confirmation SMS and payment history belong to the customer.
 */
class PaymentsController extends BaseController
{
    public static function paymentsQuery(array $deviceIds)
    {
        return DB::table('orders')
            ->leftJoin('subscriptions', 'subscriptions.order_id', '=', 'orders.id')
            ->leftJoin('devices', 'devices.id', '=', 'orders.entity_id')
            ->leftJoin('device_plans', 'device_plans.id', '=', 'orders.plan_id')
            ->leftJoin('users', 'users.id', '=', 'orders.user_id')
            ->where('orders.entity_type', 'device')
            ->whereIn('orders.entity_id', $deviceIds ?: [0])
            ->whereNotNull('orders.paid_at')
            ->orderBy('orders.paid_at', 'desc')
            ->select([
                'orders.id', 'orders.price', 'orders.paid_at', 'orders.entity_id',
                'devices.name as device_name', 'devices.plate_number', 'devices.imei',
                'device_plans.title as plan_title',
                'subscriptions.gateway', 'subscriptions.gateway_id',
                'users.email as paid_by',
            ]);
    }

    public function index(Request $request)
    {
        $from = $request->get('from', now()->startOfMonth()->toDateString());
        $to = $request->get('to', now()->toDateString());

        $query = self::paymentsQuery($this->scope->deviceIds())
            ->where('orders.paid_at', '>=', $from . ' 00:00:00')
            ->where('orders.paid_at', '<=', $to . ' 23:59:59');

        $total = (clone $query)->sum('orders.price');
        $payments = $query->paginate(50)->appends($request->query());

        $owners = $this->scope->ownersOf($payments->pluck('entity_id')->map('intval')->unique()->values()->all());

        return view('staff::payments.index', [
            'payments' => $payments,
            'owners'   => $owners,
            'total'    => round((float) $total, 2),
            'from'     => $from,
            'to'       => $to,
            'currency' => settings('currency.symbol'),
        ]);
    }

    /** Pick a customer, then his vehicles and a plan. */
    public function create(Request $request)
    {
        $customers = $this->scope->customersQuery()->orderBy('email')->get(['users.id', 'users.email', 'users.phone_number']);

        $customer = null;
        $devices = collect();
        $paidIds = [];
        $allowed = [];
        $plans = collect();
        $selected = array_map('intval', (array) $request->get('device_id', []));

        if ($request->filled('customer_id') && $this->scope->canSeeCustomer($request->get('customer_id'))) {
            $customer = User::find($request->get('customer_id'));

            $deviceIds = $this->payableDeviceIds((int) $customer->id);
            $devices = Device::whereIn('id', $deviceIds ?: [0])->orderBy('name')->get();
            $paidIds = $this->scope->paidThisMonth($deviceIds);

            // nothing chosen yet: pre-select the vehicles that are due this month
            if (!$selected) {
                $selected = array_values(array_diff($deviceIds, $paidIds));
            }

            $plans = DevicePlan::active()->with('deviceTypes:id')->orderBy('price')->get();

            foreach ($plans as $plan) {
                $typeIds = $plan->deviceTypes->pluck('id')->all();
                $allowed[$plan->id] = $devices->filter(function ($d) use ($typeIds) {
                    return empty($typeIds) || in_array($d->device_type_id, $typeIds);
                })->pluck('id')->values()->all();
            }
        }

        return view('staff::payments.create', [
            'customers' => $customers,
            'customer'  => $customer,
            'devices'   => $devices,
            'paidIds'   => $paidIds,
            'plans'     => $plans,
            'allowed'   => $allowed,
            'selected'  => $selected,
            'currency'  => settings('currency.symbol'),
        ]);
    }

    public function checkout(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'required|integer',
            'device_id'   => 'required|array|min:1',
            'device_id.*' => 'integer',
            'plan_id'     => 'required|integer',
            'quantity'    => 'nullable|integer|min:1|max:12',
        ], [
            'device_id.required' => 'Please select at least one vehicle.',
            'plan_id.required'   => 'Please select a plan.',
        ]);

        $back = redirect()->route('staff.pay.create', ['customer_id' => $request->input('customer_id')])->withInput();

        if ($validator->fails()) {
            return $back->with('error', $validator->errors()->first());
        }

        $customerId = (int) $request->input('customer_id');

        if (!$this->scope->canSeeCustomer($customerId) || !($customer = User::find($customerId))) {
            return redirect()->route('staff.pay.create')->with('error', trans('global.not_found'));
        }

        $ids = array_values(array_unique(array_map('intval', $request->input('device_id'))));
        $payable = $this->payableDeviceIds($customerId);

        if (array_diff($ids, $payable)) {
            return $back->with('error', trans('global.not_found'));
        }

        $devices = Device::whereIn('id', $ids)->get();
        $plan = DevicePlan::active()->find($request->input('plan_id'));

        if (!$plan) {
            return $back->with('error', trans('front.plan_not_found'));
        }

        foreach ($devices as $device) {
            if (!DevicePlan::active()->forDevice($device)->where('id', $plan->id)->exists()) {
                return $back->with('error', "The plan \"{$plan->title}\" is not available for \"{$device->name}\".");
            }
        }

        $quantity = max(1, min(12, (int) $request->input('quantity', 1)));
        $price = round((float) $plan->price * $quantity, 2);

        $orders = [];
        foreach ($devices as $device) {
            $orders[] = Order::create([
                'user_id'     => $customer->id,   // the payment belongs to the customer
                'plan_id'     => $plan->id,
                'plan_type'   => 'device_plan',
                'price'       => $price,
                'entity_id'   => $device->id,
                'entity_type' => 'device',
            ]);
        }

        Log::info('[staff] DGePay payment started', [
            'staff_id'    => $this->user->id,
            'staff_role'  => Roles::label($this->user),
            'customer_id' => $customer->id,
            'orders'      => collect($orders)->pluck('id')->all(),
            'device_ids'  => $ids,
            'plan_id'     => $plan->id,
            'quantity'    => $quantity,
        ]);

        try {
            // same DGePay flow as the customer "Pay for Devices" page
            return (new DgepayGateway())->checkoutMultiple($orders, $customer);
        } catch (Exception $e) {
            Log::error('[staff] DGePay checkout error: ' . $e->getMessage());

            return $back->with('error', 'The payment could not be started. Please try again in a few minutes.');
        }
    }

    /** Vehicles of the customer this staff user may take a payment for. */
    private function payableDeviceIds(int $customerId): array
    {
        return array_values(array_intersect(
            $this->scope->devicesOfCustomers([$customerId]),
            $this->scope->deviceIds()
        ));
    }
}
