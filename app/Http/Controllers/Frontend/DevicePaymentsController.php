<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Order;
use Tobuli\Entities\Subscription;
use Tobuli\Helpers\Payments\Gateways\DgepayGateway;

/**
 * Customer "Pay for Devices": the logged-in user selects one or more of his own devices,
 * picks a device plan and pays the total in one DGePay payment.
 * All selected devices are activated when DGePay confirms the payment.
 */
class DevicePaymentsController extends Controller
{
    public function index()
    {
        $devices = $this->user->devices()
            ->reorder('devices.name', 'asc')
            ->get(['devices.id', 'devices.name', 'devices.imei', 'devices.plate_number', 'devices.expiration_date', 'devices.device_type_id', 'devices.active']);

        // opened from the admin "Pay" button (?device_id[]=X): also show that device when the
        // logged-in user may edit it, even if it is not attached to his own account
        $selected = array_map('intval', (array) request('device_id', []));
        $extra = $this->payableDevices(array_diff($selected, $devices->pluck('id')->all()));

        if ($extra->count()) {
            $devices = $extra->concat($devices)->values();
        }

        $plans = DevicePlan::active()->with('deviceTypes:id')->orderBy('price')->get();

        // which of the user's devices each plan can be used for (plans can be limited to device types)
        $allowed = [];

        foreach ($plans as $plan) {
            $typeIds = $plan->deviceTypes->pluck('id')->all();

            $allowed[$plan->id] = $devices
                ->filter(function ($device) use ($typeIds) {
                    return empty($typeIds) || in_array($device->device_type_id, $typeIds);
                })
                ->pluck('id')
                ->values()
                ->all();
        }

        return view('front::DevicePayments.index', [
            'devices'  => $devices,
            'plans'    => $plans,
            'allowed'  => $allowed,
            'currency' => settings('currency.symbol'),
            'selected' => $selected,
        ]);
    }

    public function checkout(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'device_id'   => 'required|array|min:1',
            'device_id.*' => 'integer',
            'plan_id'     => 'required|integer',
            'quantity'    => 'nullable|integer|min:1|max:12',
        ], [
            'device_id.required' => 'Please select at least one device.',
            'plan_id.required'   => 'Please select a plan.',
        ]);

        if ($validator->fails()) {
            return Redirect::route('payments.devices')
                ->withInput()
                ->with('message', $validator->errors()->first());
        }

        $ids = array_values(array_unique(array_map('intval', $request->input('device_id'))));

        // the user's own devices, or devices he may edit (admin / manager)
        $devices = $this->payableDevices($ids);

        if ($devices->count() !== count($ids)) {
            return Redirect::route('payments.devices')
                ->withInput()
                ->with('message', trans('global.not_found'));
        }

        $plan = DevicePlan::active()->find($request->input('plan_id'));

        if (!$plan) {
            return Redirect::route('payments.devices')
                ->withInput()
                ->with('message', trans('front.plan_not_found'));
        }

        // the plan must be available for every selected device (same rule as the single-device flow)
        foreach ($devices as $device) {
            if (!DevicePlan::active()->forDevice($device)->where('id', $plan->id)->exists()) {
                return Redirect::route('payments.devices')
                    ->withInput()
                    ->with('message', "The plan \"{$plan->title}\" is not available for \"{$device->name}\".");
            }
        }

        // number of plan periods to pay for (e.g. monthly plan x 2 = 2 months)
        $quantity = max(1, min(12, (int) $request->input('quantity', 1)));
        $price    = round((float) $plan->price * $quantity, 2);

        $orders = [];

        foreach ($devices as $device) {
            $orders[] = Order::create([
                'user_id'     => $this->user->id,
                'plan_id'     => $plan->id,
                'plan_type'   => 'device_plan',
                'price'       => $price,
                'entity_id'   => $device->id,
                'entity_type' => 'device',
            ]);
        }

        try {
            return (new DgepayGateway())->checkoutMultiple($orders, $this->user);
        } catch (Exception $exception) {
            \Log::error('DevicePayments checkout error: ' . $exception->getMessage());

            return Redirect::route('payments.devices')
                ->withInput()
                ->with('message', 'The payment could not be started. Please try again in a few minutes.');
        }
    }

    /**
     * Summary after a DGePay payment: every device paid in the transaction with its new expiry date.
     */
    public function success(Request $request)
    {
        $txn  = (string) $request->query('txn', '');
        $main = $txn !== '' ? Subscription::where('gateway_id', $txn)->with('order')->first() : null;

        if (!$main || !$main->order) {
            return Redirect::route('payments.success');
        }

        // only the person who paid (or an admin) can see this page
        if ((int) $main->user_id !== (int) $this->user->id && !$this->user->isAdmin()) {
            return Redirect::route('payments.success');
        }

        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $txn) . '-D%';

        $subscriptions = collect([$main])->concat(
            Subscription::where('gateway_id', 'like', $like)->with('order')->orderBy('id')->get()
        );

        $rows  = [];
        $total = 0;

        foreach ($subscriptions as $subscription) {
            $order  = $subscription->order;
            $device = $order ? $order->entity : null;
            $plan   = $order ? $order->plan : null;
            $amount = $order ? (float) $order->price : 0;

            $total += $amount;

            $rows[] = [
                'name'       => $device->name ?? ('#' . ($order->entity_id ?? '?')),
                'imei'       => $device->imei ?? '',
                'plan'       => $plan->title ?? '-',
                'amount'     => $amount,
                'paid'       => $order ? $order->isPaid() : false,
                'expiration' => $device->expiration_date ?? null,
            ];
        }

        $allPaid = collect($rows)->every(function ($row) { return $row['paid']; });

        return view('front::DevicePayments.success', [
            'rows'     => $rows,
            'total'    => round($total, 2),
            'allPaid'  => $allPaid,
            'txn'      => $txn,
            'currency' => settings('currency.symbol'),
        ]);
    }

    /**
     * Devices (by id) the logged-in user may pay for:
     * his own devices, or devices he is allowed to edit (same permission as the admin "Pay" button).
     */
    private function payableDevices(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if (empty($ids)) {
            return collect();
        }

        $own = $this->user->devices()->whereIn('devices.id', $ids)->pluck('devices.id')->map(function ($id) { return (int) $id; })->all();

        return Device::whereIn('id', $ids)->get()->filter(function (Device $device) use ($own) {
            return in_array((int) $device->id, $own, true) || $this->user->can('edit', $device);
        })->values();
    }
}
