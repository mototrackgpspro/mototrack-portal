<?php

namespace Tobuli\Services\AmarTeam;

use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Order;
use Tobuli\Services\PermissionService;

/**
 * Paid device renewals for Amar Team (GET api/webhooks/amar-team/payments).
 *
 * Paid device orders (orders.entity_type = device, paid_at set), oldest first, after a cursor:
 *   paid_at > since, or paid_at = since and order id > after_id
 * Amar Team keeps the last (paid_at, id) it saved and asks for the next page every few minutes.
 * The cursor may go back at most services.amar_team.payment_feed_days days (default 14): payments of days Amar Team
 * missed (sync down, server error ...) are still sent when it asks again. Before, only today's payments were sent and a
 * missed day was lost for good.
 *
 * gateway = "dgepay" or "bkash" for app / web payments (multi-device payments have "<txn>-D1", "<txn>-D2"... ids),
 * "admin" for payments recorded by an admin in the portal. Amar Team decides which gateways it posts.
 * Read only: nothing in the portal is changed.
 */
class PaymentFeed
{
    const MAX_LIMIT = 500;

    /**
     * @return array{items: array, next: array|null, timezone: string}
     */
    public function page(?string $since, int $afterId, int $limit): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        // at most N days back (portal time): an older cursor is moved up to that day; no cursor = from today
        $days = max(0, (int) config('services.amar_team.payment_feed_days', 14));
        $oldest = date('Y-m-d 00:00:00', strtotime("-{$days} days"));
        $since = $this->validDate($since) ?: date('Y-m-d 00:00:00');
        if ($since < $oldest) {
            $since = $oldest;
            $afterId = 0;
        }

        $orders = Order::query()
            ->where('entity_type', 'device')
            ->whereNotNull('paid_at')
            // bKash sandbox tests are not real money
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))->from('subscriptions')
                    ->whereColumn('subscriptions.order_id', 'orders.id')
                    ->where('subscriptions.gateway_id', 'like', 'TEST-%');
            })
            ->where(function ($query) use ($since, $afterId) {
                $query->where('paid_at', '>', $since)
                    ->orWhere(function ($same) use ($since, $afterId) {
                        $same->where('paid_at', $since)->where('id', '>', $afterId);
                    });
            })
            ->orderBy('paid_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($orders->isEmpty()) {
            return ['items' => [], 'next' => null, 'timezone' => config('app.timezone')];
        }

        $orderIds  = $orders->pluck('id')->all();
        $deviceIds = $orders->pluck('entity_id')->unique()->values()->all();

        // first subscription of each order (gateway + transaction id)
        $subscriptions = DB::table('subscriptions')
            ->whereIn('order_id', $orderIds)
            ->orderBy('id')
            ->get(['order_id', 'gateway', 'gateway_id', 'expiration_date'])
            ->groupBy('order_id')
            ->map(function ($rows) { return $rows->first(); });

        $devices = DB::table('devices')
            ->whereIn('id', $deviceIds)
            ->get(['id', 'imei', 'name', 'plate_number', 'expiration_date', 'device_model', 'sim_number', 'icon_id'])
            ->keyBy('id');

        // the customer = the non-admin user the device belongs to (the payer can be an admin)
        $owners = DB::table('user_device_pivot as p')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->whereIn('p.device_id', $deviceIds)
            ->where('u.group_id', '!=', PermissionService::GROUP_ADMIN)
            ->orderByRaw('(u.group_id = 2) desc')   // a real customer first, then staff/other roles
            ->orderBy('u.id')
            ->get(['p.device_id', 'u.id', 'u.username', 'u.phone_number', 'u.email'])
            ->groupBy('device_id')
            ->map(function ($rows) { return $rows->first(); });

        $plans = DB::table('device_plans')
            ->whereIn('id', $orders->where('plan_type', 'device_plan')->pluck('plan_id')->filter()->unique()->values()->all())
            ->get(['id', 'title', 'price', 'duration_type', 'duration_value', 'bonus_value'])
            ->keyBy('id');

        $items = $orders->map(function (Order $order) use ($subscriptions, $devices, $owners, $plans) {
            $subscription = $subscriptions->get($order->id);
            $device = $devices->get($order->entity_id);
            $owner = $owners->get($order->entity_id);
            $plan = $order->plan_type === 'device_plan' ? $plans->get($order->plan_id) : null;
            $periods = $this->periods((float) $order->price, $plan ? (float) $plan->price : 0);
            $gatewayId = $subscription->gateway_id ?? null;

            return [
                'order_id'       => (int) $order->id,
                'paid_at'        => (string) $order->paid_at,           // portal time (see "timezone")
                'amount'         => number_format((float) $order->price, 2, '.', ''),
                'gateway'        => $subscription->gateway ?? null,      // dgepay, admin...
                'transaction_id' => $gatewayId ? preg_replace('/-D\d+$/', '', $gatewayId) : null, // one per payment
                'gateway_id'     => $gatewayId,                         // per device ("<txn>-D2" for the 2nd device)
                'plan'           => $plan ? [
                    'id'             => (int) $plan->id,
                    'title'          => (string) $plan->title,
                    'price'          => number_format((float) $plan->price, 2, '.', ''),
                    'duration_type'  => $plan->duration_type,
                    'duration_value' => (int) $plan->duration_value,
                    'free_months'    => max(0, (int) $plan->bonus_value),
                ] : null,
                'periods'        => $periods,                           // how many plan periods were bought
                'months'         => $plan ? $this->months($plan->duration_type, (int) $plan->duration_value) * $periods : null,
                'device'         => $device ? [
                    'id'              => (int) $device->id,
                    'imei'            => (string) $device->imei,
                    'name'            => $device->name,
                    'plate_number'    => $device->plate_number,
                    'expiration_date' => $this->validDate($device->expiration_date), // now, after the renewal
                    // so Amar Team can fill a device it makes from this payment
                    'model'           => $device->device_model,
                    'sim_number'      => $device->sim_number,
                    'icon_id'         => $device->icon_id ? (int) $device->icon_id : null,
                ] : ['id' => (int) $order->entity_id, 'imei' => null, 'name' => null, 'plate_number' => null, 'expiration_date' => null, 'model' => null, 'sim_number' => null, 'icon_id' => null],
                'customer'       => $owner ? [
                    'user_id'  => (int) $owner->id,
                    'username' => $owner->username,                     // = Amar Team customer code (lower case)
                    'phone'    => $owner->phone_number,
                    'email'    => $owner->email,
                ] : null,
            ];
        })->values()->all();

        $last = $orders->last();

        return [
            'items'    => $items,
            // ask again with these to get the next page (null = this was the last page)
            'next'     => $orders->count() === $limit ? ['since' => (string) $last->paid_at, 'after_id' => (int) $last->id] : null,
            'timezone' => config('app.timezone'),
        ];
    }

    /** order price / plan price when it is a whole multiple (the "quantity" box), else 1 */
    private function periods(float $price, float $planPrice): int
    {
        if ($planPrice <= 0 || $price <= 0) {
            return 1;
        }

        $ratio = $price / $planPrice;
        $periods = (int) round($ratio);

        return ($periods >= 2 && abs($ratio - $periods) <= 0.001) ? min(12, $periods) : 1;
    }

    /** one plan period in months: 1 month, 1 year = 12, 30 days = 1 (at least 1) */
    private function months($type, int $value): int
    {
        $value = max(1, $value);

        switch ($type) {
            case 'years':
                return $value * 12;
            case 'days':
                return max(1, (int) round($value / 30));
            default:
                return $value;
        }
    }

    /** "Y-m-d H:i:s" or null ("0000-00-00 ..." and junk = null) */
    private function validDate($value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return null;
        }

        $time = strtotime($value);

        return $time ? date('Y-m-d H:i:s', $time) : null;
    }
}
