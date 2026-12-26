<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Order;
use Tobuli\Entities\Subscription;
use Tobuli\Helpers\Payments\Gateways\DgepayGateway;
use Tobuli\Helpers\Payments\PaymentOptions;

/**
 * Customer "Pay for Devices": the logged-in user selects one or more of his own devices,
 * picks a device plan and pays the total in one DGePay payment.
 * All selected devices are activated when DGePay confirms the payment.
 *
 * Plans follow the USER, not the device type: a normal user sees the plans assigned to him
 * (Admin -> Users -> Device plans, or every plan when none is assigned); for a device paid by an admin or a manager
 * the plans of the device's customer apply. When the logged-in user is an ADMIN the payment is recorded directly
 * (same data as a DGePay payment) and DGePay is not used.
 */
class DevicePaymentsController extends Controller
{
    public function index()
    {
        if (! $this->user->isAdmin()) {
            abort(403);   // MotoTrack: payments from the portal are admin only
        }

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

        // normal user: only his plans; admin / manager: every plan, limited per device by the device's customer
        $plans = $this->payerIsStaff()
            ? DevicePlan::active()->orderBy('price')->get()
            : DevicePlan::active()->forUser($this->user)->orderBy('price')->get();

        $planIdsByDevice = $this->planIdsByDevice($devices->pluck('id')->all());

        // which of the listed devices each plan can be used for
        $allowed = [];

        foreach ($plans as $plan) {
            $allowed[$plan->id] = $devices
                ->filter(function ($device) use ($plan, $planIdsByDevice) {
                    return in_array((int) $plan->id, $planIdsByDevice[(int) $device->id] ?? [], true);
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
            'isAdmin'  => $this->canMarkPaid(),   // view flag: true = no DGePay, saved as paid
        ]);
    }

    public function checkout(Request $request)
    {
        if (! $this->user->isAdmin()) {
            abort(403);   // MotoTrack: payments from the portal are admin only
        }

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

        // the plan must be available for every selected device (plans follow the user, not the device type)
        $planIdsByDevice = $this->planIdsByDevice($devices->pluck('id')->all());

        foreach ($devices as $device) {
            if (!in_array((int) $plan->id, $planIdsByDevice[(int) $device->id] ?? [], true)) {
                return Redirect::route('payments.devices')
                    ->withInput()
                    ->with('message', "The plan \"{$plan->title}\" is not available for \"{$device->name}\".");
            }
        }

        // number of plan periods to pay for (e.g. monthly plan x 2 = 2 months)
        $quantity = max(1, min(12, (int) $request->input('quantity', 1)));
        $price    = round((float) $plan->price * $quantity, 2);

        $makeOrders = function () use ($devices, $plan, $price) {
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

            return $orders;
        };

        // Admin: no DGePay. The payment is recorded as paid and the devices are activated right away.
        if ($this->canMarkPaid()) {
            try {
                $gateway = new DgepayGateway();

                $txn = DB::transaction(function () use ($makeOrders, $gateway) {
                    return $gateway->recordAdminPayment($makeOrders(), $this->user);
                });
            } catch (Exception $exception) {
                \Log::error('DevicePayments admin payment error: ' . $exception->getMessage());

                return Redirect::route('payments.devices')
                    ->withInput()
                    ->with('message', 'The payment could not be saved, nothing was changed. Please try again.');
            }

            \Log::info('DevicePayments: admin payment recorded', ['txn' => $txn, 'admin_id' => $this->user->id, 'devices' => $devices->pluck('id')->all()]);

            $gateway->notifyPaid($txn);

            return Redirect::route('payments.devices.success', ['txn' => $txn]);
        }

        // DGePay switched off on Admin > Billing > Payment gateways
        if (! PaymentOptions::isEnabled('dgepay')) {
            return Redirect::route('payments.devices')
                ->withInput()
                ->with('message', 'Online payment (DGePay) is turned off right now.');
        }

        $orders = $makeOrders();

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
        if ((int) $main->user_id !== (int) $this->user->id && !$this->canMarkPaid()) {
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

    /** Admin and managers (reseller / operator / supervisor) pay for other people's devices. */
    /**
     * Only an Admin or a National user may record a payment without DGePay (it is saved as paid right away).
     * A normal user, a Manager, an Operator or a Supervisor must pay through the DGePay gateway.
     */
    private function canMarkPaid(): bool
    {
        return $this->user->isAdmin() || $this->user->isNational();
    }

    private function payerIsStaff(): bool
    {
        return $this->user->isAdmin() || $this->user->isManager();
    }

    /**
     * [device id => ids of the active plans that may be used for it].
     * Normal user: his own plans for every device. Admin / manager: the plans of the device's customer
     * (every plan when the device has no customer or the customer has no plan assigned).
     */
    private function planIdsByDevice(array $deviceIds): array
    {
        $cache  = [];
        $planIds = function (\Tobuli\Entities\User $user) use (&$cache) {
            return $cache[$user->id] ?? ($cache[$user->id] = DevicePlan::active()->forUser($user)->pluck('id')->map(function ($id) { return (int) $id; })->all());
        };

        $all = DevicePlan::active()->pluck('id')->map(function ($id) { return (int) $id; })->all();
        $out = [];

        if (!$this->payerIsStaff()) {
            $mine = $planIds($this->user);

            foreach ($deviceIds as $id) {
                $out[(int) $id] = $mine;
            }

            return $out;
        }

        $owners = DB::table('user_device_pivot')
            ->join('users', 'users.id', '=', 'user_device_pivot.user_id')
            ->whereIn('user_device_pivot.device_id', $deviceIds ?: [0])
            ->where('users.group_id', 2)
            ->whereNull('users.deleted_at')
            ->orderBy('users.id')
            ->get(['user_device_pivot.device_id', 'users.id as user_id']);

        $ownerOf = [];

        foreach ($owners as $row) {
            $ownerOf[(int) $row->device_id] = $ownerOf[(int) $row->device_id] ?? (int) $row->user_id;
        }

        $users = \Tobuli\Entities\User::whereIn('id', array_values($ownerOf) ?: [0])->get()->keyBy('id');

        foreach ($deviceIds as $id) {
            $owner = $users->get($ownerOf[(int) $id] ?? 0);

            $out[(int) $id] = $owner ? $planIds($owner) : $all;
        }

        return $out;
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
