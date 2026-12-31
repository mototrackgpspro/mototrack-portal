<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Order;
use Tobuli\Entities\Subscription;
use Tobuli\Helpers\Payments\Gateways\BkashGateway;
use Tobuli\Helpers\Payments\Gateways\DgepayGateway;
use Tobuli\Helpers\Payments\PaymentOptions;
use Validator;

/**
 * MotoTrack: renewal payments from the mobile app, handled on the server like the web "Pay for Devices" page.
 *
 * 1. POST /api/payments/checkout  -> the server creates the orders, starts DGePay and returns the page address.
 * 2. The app shows the DGePay page. DGePay notifies the server (IPN), which renews the devices and records the
 *    payment - even if the app is closed. `php artisan dgepay:reconcile` checks anything still pending.
 * 3. GET /api/payments/status?transaction_id=... -> the app asks for the result (also checks DGePay once more).
 *
 * The payment keys stay on the server; the app no longer needs them.
 *
 * bKash (gateway=bkash) works the same way: its page returns to /payments/bkash/return, where the server takes the money
 * and renews the devices, then goes on to the same return_url. `php artisan bkash:reconcile` is its safety net.
 */
class AppPaymentsController extends Controller
{
    /**
     * POST /api/payments/checkout
     * Params: device_ids[] (required), plan_id (required), quantity (1-12, default 1 = number of plan periods),
     *         gateway ('dgepay' or 'bkash', default 'dgepay' for the app versions that do not send it)
     * Success: { status: 1, transaction_id, payment_url, return_url, amount }
     */
    public function checkout(Request $request)
    {
        if ($this->user && $this->user->isSubAccount()) {
            return Response::json(['status' => 0, 'message' => 'Billing is managed by the main account.'], 403);
        }

        $gateway = (string) $request->input('gateway', 'dgepay');

        // switched off on Admin > Billing > Payment gateways: no new payments from the apps
        if (!isset(PaymentOptions::APP_METHODS[$gateway]) || !PaymentOptions::isEnabled($gateway, $this->user)) {
            return Response::json(['status' => 0, 'message' => 'Online payment is turned off right now. Please contact MotoTrack to renew.'], 403);
        }

        $input = $request->all();

        if (isset($input['device_id']) && !isset($input['device_ids'])) {
            $input['device_ids'] = (array) $input['device_id'];
        }

        if (isset($input['device_ids']) && !is_array($input['device_ids'])) {
            $input['device_ids'] = array_filter(explode(',', (string) $input['device_ids']));
        }

        $validator = Validator::make($input, [
            'device_ids'   => 'required|array|min:1',
            'device_ids.*' => 'integer',
            'plan_id'      => 'required|integer',
            'quantity'     => 'nullable|integer|min:1|max:12',
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $deviceIds = array_values(array_unique(array_map('intval', $input['device_ids'])));

        // MotoTrack: only plans assigned to this user can be bought
        $plan = DevicePlan::active()->forUser($this->user)->find($input['plan_id']);

        if (!$plan) {
            return Response::json(['status' => 0, 'message' => 'Plan not found'], 404);
        }

        // only the customer's own devices
        $devices = $this->user->accessibleDevices()
            ->whereIn('devices.id', $deviceIds)
            ->get()
            ->keyBy('id');

        $missing = array_values(array_diff($deviceIds, $devices->keys()->all()));

        if ($missing) {
            return Response::json(['status' => 0, 'message' => 'Device not found', 'errors' => ['device_ids' => $missing]], 404);
        }

        // MotoTrack: a vehicle that is on a plan is renewed with that same plan only (see devicePlanIds)
        $devicePlanIds = $this->devicePlanIds($devices->load('plans'));
        $otherPlan = array_keys(array_filter($devicePlanIds, function ($planId) use ($plan) {
            return $planId !== null && $planId !== (int) $plan->id;
        }));

        if ($otherPlan) {
            return Response::json([
                'status'  => 0,
                'message' => 'Some selected vehicles are on another plan. Choose their plan, or pay for them separately.',
                'errors'  => ['device_ids' => $otherPlan],
            ], 422);
        }

        $quantity = max(1, min(12, (int) ($input['quantity'] ?? 1)));
        $price    = round((float) $plan->price * $quantity, 2);

        if ($price <= 0) {
            return Response::json(['status' => 0, 'message' => 'This plan has no price, please choose another plan'], 422);
        }

        $orders = [];

        foreach ($deviceIds as $deviceId) {
            $orders[] = Order::create([
                'user_id'     => $this->user->id,
                'plan_id'     => $plan->id,
                'plan_type'   => 'device_plan',
                'price'       => $price,
                'entity_id'   => $deviceId,
                'entity_type' => 'device',
            ]);
        }

        // DGePay sends the customer here after paying; the app catches this address and does not load it
        $returnUrl = route('payment_link.return');

        try {
            $result = $gateway === 'bkash'
                ? (new BkashGateway())->start($orders, $this->user)
                : (new DgepayGateway())->startMultiple($orders, $this->user, $returnUrl);
        } catch (\Throwable $e) {
            \Log::error('AppPayments checkout error: ' . $e->getMessage());

            return Response::json([
                'status'  => 0,
                'message' => 'The payment could not be started. Please try again in a few minutes.',
            ], 502);
        }

        return Response::json([
            'status'         => 1,
            'gateway'        => $gateway,
            'transaction_id' => $result['transaction_id'],
            'payment_url'    => $result['payment_url'],
            'return_url'     => $returnUrl,
            'amount'         => $result['amount'],
        ]);
    }

    /**
     * GET /api/payments/device-plans
     * The plan each of the user's vehicles must be renewed with: { status: 1, items: { "<device id>": <plan id>|null } }
     * null = any plan the user may buy (see devicePlanIds).
     */
    public function devicePlans()
    {
        if ($this->user && $this->user->isSubAccount()) {
            return Response::json(['status' => 1, 'items' => (object) []]);
        }

        $devices = $this->user->accessibleDevices()->with('plans')->get(['devices.id']);

        return Response::json(['status' => 1, 'items' => (object) $this->devicePlanIds($devices)]);
    }

    /**
     * MotoTrack: the device plan, for the check before paying. A vehicle keeps the plan it was last renewed with
     * (device_device_plan, written by Device::activate on every paid renewal, web or app). It is null - any plan the
     * user may buy - when the vehicle has no plan yet, or its plan is switched off or no longer offered to this user.
     *
     * @return array<int, int|null> device id => plan id
     */
    private function devicePlanIds($devices): array
    {
        $buyable = DevicePlan::active()->forUser($this->user)->pluck('device_plans.id')->map(function ($id) {
            return (int) $id;
        })->all();

        $result = [];

        foreach ($devices as $device) {
            $planId = (int) optional($device->plans->first())->id;
            $result[(int) $device->id] = in_array($planId, $buyable, true) ? $planId : null;
        }

        return $result;
    }

    /**
     * GET /api/payments/status?transaction_id=MOTO-...
     * Paid:     { status: 1, message, data: { transaction_id, amount, devices: [{ device_id, device_name, paid, expiration_date }] } }
     * Not yet:  { status: 0, pending: true, message }
     * bKash cancelled / refused: { status: 0, pending: false, cancelled: true, message }
     */
    public function status(Request $request)
    {
        if ($this->user && $this->user->isSubAccount()) {
            return Response::json(['status' => 0, 'message' => 'Billing is managed by the main account.'], 403);
        }

        $txn = trim((string) $request->input('transaction_id', ''));

        if ($txn === '') {
            return Response::json(['status' => 0, 'message' => 'transaction_id is required'], 422);
        }

        $isBkash = Subscription::where('gateway', 'bkash')->where('gateway_id', $txn)->exists();
        $gateway = $isBkash ? new BkashGateway() : new DgepayGateway();
        $subscriptions = $gateway->paymentSubscriptions($txn);
        $main = $subscriptions->first();

        if (!$main || !$main->order || ((int) $main->user_id !== (int) $this->user->id && !$this->user->isAdmin())) {
            return Response::json(['status' => 0, 'message' => 'Payment not found'], 404);
        }

        // ask DGePay / bKash once more and renew the devices if it is paid (safe to call again: paid orders are skipped)
        try {
            $gateway->reconcile($main);
        } catch (\Throwable $e) {
            \Log::warning('AppPayments status check failed: ' . $e->getMessage(), ['transaction_id' => $txn]);
        }

        $devices = [];
        $amount = 0;
        $allPaid = true;

        foreach ($gateway->paymentSubscriptions($txn) as $subscription) {
            $order  = $subscription->order ? $subscription->order->fresh() : null;
            $device = $order ? $order->entity : null;
            $paid   = $order ? $order->isPaid() : false;

            $allPaid = $allPaid && $paid;
            $amount += $order ? (float) $order->price : 0;

            $devices[] = [
                'device_id'       => $order->entity_id ?? null,
                'device_name'     => $device->name ?? null,
                'paid'            => $paid,
                'expiration_date' => $device->expiration_date ?? null,
                'device_expiration' => $device->expiration_date ?? null, // same value, name the app already uses
            ];
        }

        $bkashStatus = $isBkash ? optional($gateway->paymentOf($txn))->status : null;

        if (!$allPaid && in_array($bkashStatus, ['cancelled', 'failed', 'mismatch'], true)) {
            return Response::json([
                'status'    => 0,
                'pending'   => false,
                'cancelled' => $bkashStatus !== 'mismatch',
                'message'   => $bkashStatus === 'mismatch'
                    ? 'We received a different amount than the bill. Please contact MotoTrack with your bKash transaction ID.'
                    : 'The bKash payment was not completed. Your vehicles were not renewed.',
                'data'      => ['transaction_id' => $txn, 'devices' => $devices],
            ]);
        }

        if (!$allPaid) {
            return Response::json([
                'status'  => 0,
                'pending' => true,
                'message' => 'The payment is not confirmed yet. If you paid, it will be added automatically within a few minutes.',
                'data'    => ['transaction_id' => $txn, 'devices' => $devices],
            ]);
        }

        return Response::json([
            'status'  => 1,
            'message' => 'Payment received',
            'data'    => [
                'transaction_id' => $txn,
                'amount'         => round($amount, 2),
                'devices'        => $devices,
            ],
        ]);
    }
}
