<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Tobuli\Entities\Device;
use Illuminate\Support\Facades\DB;

class PaymentReportController extends Controller
{
    public function index()
    {
        if ($this->user && $this->user->isSubAccount()) {
            return response()->json([
                'status'  => 0,
                'message' => 'Billing and payment reports are managed by the main account.',
            ], 403);
        }

        // the app sends `per_page`, older callers `limit`
        $limit = (int) request('limit', request('per_page', 25));

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        $latestPaidOrders = DB::table('orders')
            ->select('entity_id', DB::raw('MAX(id) as latest_paid_order_id'))
            ->where('entity_type', 'device')
            ->whereNotNull('paid_at')
            ->groupBy('entity_id');

        $latestOrders = DB::table('orders')
            ->select('entity_id', DB::raw('MAX(id) as latest_order_id'))
            ->where('entity_type', 'device')
            ->groupBy('entity_id');

        $devicesQuery = Device::query()
            ->join('user_device_pivot', 'devices.id', '=', 'user_device_pivot.device_id')
            ->where('user_device_pivot.user_id', $this->user->id)
            ->leftJoin('users', 'users.id', '=', 'user_device_pivot.user_id')
            ->leftJoin('clients', 'clients.id', '=', 'users.client_id')
            ->leftJoinSub($latestPaidOrders, 'lpo', function ($join) {
                $join->on('devices.id', '=', 'lpo.entity_id');
            })
            ->leftJoin('orders as paid_order', 'paid_order.id', '=', 'lpo.latest_paid_order_id')
            ->leftJoinSub($latestOrders, 'lo', function ($join) {
                $join->on('devices.id', '=', 'lo.entity_id');
            })
            ->leftJoin('orders as latest_order', 'latest_order.id', '=', 'lo.latest_order_id')
            ->select(
                'devices.id',
                'devices.name',
                'devices.plate_number',
                'devices.expiration_date',
                DB::raw("CONCAT(COALESCE(clients.first_name, ''), ' ', COALESCE(clients.last_name, '')) AS customer_name"),
                'paid_order.paid_at',
                'paid_order.price as paid_price',
                'latest_order.price'
            )
            ->groupBy('devices.id', 'devices.name', 'devices.plate_number', 'devices.expiration_date')
            ->orderBy('devices.id', 'desc');

        $allItems = $devicesQuery->get();

        $now  = Carbon::now();
        $rows = [];
        $totalPaidAmount = 0;
        $totalDueAmount  = 0;

        foreach ($allItems as $row) {
            // MotoTrack: "0000-00-00 ..." means no expiry (unlimited), not "expired"
            $hasExpiration  = $row->expiration_date && strpos((string) $row->expiration_date, '0000-00-00') !== 0;
            $expirationDate = $hasExpiration ? Carbon::parse($row->expiration_date) : null;
            // MotoTrack: a device expires at 12 PM (BD) on its expiry date
            $isExpired      = $expirationDate && \Tobuli\Entities\Device::expiryMoment($row->expiration_date)->lte($now);
            $isExpiringSoon = $expirationDate && !$isExpired && $expirationDate->diffInDays($now) <= 30;
            $isPaid         = !is_null($row->paid_at);

            if ($isExpired) {
                $paymentStatus = 'expired';
            } elseif ($isExpiringSoon) {
                $paymentStatus = 'expiring_soon';
            } elseif ($isPaid) {
                $paymentStatus = 'paid';
            } else {
                $paymentStatus = 'due';
            }

            // paid: what the last paid order cost (not an unpaid checkout started later); due: the latest order
            $amount = $isPaid
                ? ($row->paid_price ? (float) $row->paid_price : 0)
                : ($row->price ? (float) $row->price : 0);

            if ($isPaid) {
                $totalPaidAmount += $amount;
            } else {
                $totalDueAmount += $amount;
            }

            $rows[] = [
                'device_id'       => (int) $row->id,
                'name'            => $row->name,
                'plate_number'    => $row->plate_number,
                'customer_name'   => trim($row->customer_name) ?: $this->user->email,
                // MotoTrack: full stored value, same as the web Devices list and GET /vehicles/{id}
                'expiration_date' => $expirationDate ? $expirationDate->format('Y-m-d H:i:s') : null,
                'payment_status'  => $paymentStatus,
                'last_payment'    => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d') : null,
                'amount'          => $amount ? $amount : null,
                'is_expired'      => $isExpired,
                'is_expiring_soon'=> $isExpiringSoon,
            ];
        }

        // MotoTrack: every paid renewal of the customer's vehicles (one row per payment, newest first), for the
        // Payments report. A vehicle can have several; the device rows above only show its latest one.
        $payments = $this->paidPayments();
        $totalPaidAmount = array_sum(array_column($payments, 'amount'));

        $total       = count($rows);
        $currentPage = Paginator::resolveCurrentPage();
        $offset      = ($currentPage - 1) * $limit;
        $paginated   = array_slice($rows, $offset, $limit);

        return response()->json([
            'status'     => 1,
            'totals'     => [
                'paid_amount' => round($totalPaidAmount, 2),
                'due_amount'  => round($totalDueAmount, 2),
            ],
            'pagination' => [
                'current_page' => $currentPage,
                'per_page'     => $limit,
                'total'        => $total,
                'last_page'    => (int) ceil($total / $limit),
                'from'         => $total > 0 ? $offset + 1 : 0,
                'to'           => min($offset + $limit, $total),
            ],
            'items' => $paginated,
            'payments' => $payments,
        ]);
    }

    /**
     * Paid orders of the customer's vehicles, newest first:
     * [{ order_id, device_id, name, plate_number, amount, paid_at, plan, transaction_id, expiration_date }]
     */
    private function paidPayments(): array
    {
        $rows = DB::table('orders')
            ->join('user_device_pivot', 'user_device_pivot.device_id', '=', 'orders.entity_id')
            ->join('devices', 'devices.id', '=', 'orders.entity_id')
            ->leftJoin('subscriptions', 'subscriptions.order_id', '=', 'orders.id')
            ->leftJoin('device_plans', function ($join) {
                $join->on('device_plans.id', '=', 'orders.plan_id')
                    ->where('orders.plan_type', '=', 'device_plan');
            })
            ->where('user_device_pivot.user_id', $this->user->id)
            ->where('orders.entity_type', 'device')
            ->whereNotNull('orders.paid_at')
            ->select(
                'orders.id as order_id',
                'orders.entity_id as device_id',
                'orders.price',
                'orders.paid_at',
                'devices.name',
                'devices.plate_number',
                'devices.expiration_date',
                'device_plans.title as plan',
                DB::raw('MIN(subscriptions.gateway_id) as transaction_id')
            )
            ->groupBy(
                'orders.id', 'orders.entity_id', 'orders.price', 'orders.paid_at',
                'devices.name', 'devices.plate_number', 'devices.expiration_date', 'device_plans.title'
            )
            ->orderBy('orders.paid_at', 'desc')
            ->orderBy('orders.id', 'desc')
            ->limit(500)
            ->get();

        return $rows->map(function ($row) {
            return [
                'order_id'        => (int) $row->order_id,
                'device_id'       => (int) $row->device_id,
                'name'            => $row->name,
                'plate_number'    => $row->plate_number,
                'amount'          => $row->price ? round((float) $row->price, 2) : 0,
                'paid_at'         => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d H:i:s') : null,
                'plan'            => $row->plan,
                'transaction_id'  => $row->transaction_id,
                'expiration_date' => $row->expiration_date ? Carbon::parse($row->expiration_date)->format('Y-m-d') : null,
            ];
        })->values()->all();
    }

}
