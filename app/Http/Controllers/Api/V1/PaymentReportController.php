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
        $limit = (int) request('limit', 25);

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
                'latest_order.price'
            )
            ->groupBy('devices.id', 'devices.name', 'devices.plate_number', 'devices.expiration_date')
            ->orderBy('devices.name', 'asc');

        $allItems = $devicesQuery->get();

        $now  = Carbon::now();
        $rows = [];
        $totalPaidAmount = 0;
        $totalDueAmount  = 0;

        foreach ($allItems as $row) {
            $expirationDate = $row->expiration_date ? Carbon::parse($row->expiration_date) : null;
            $isExpired      = $expirationDate && $expirationDate->lt($now);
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

            $amount = $row->price ? (float) $row->price : 0;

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
                'expiration_date' => $expirationDate ? $expirationDate->format('Y-m-d') : null,
                'payment_status'  => $paymentStatus,
                'last_payment'    => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d') : null,
                'amount'          => $amount ? $amount : null,
                'is_expired'      => $isExpired,
                'is_expiring_soon'=> $isExpiringSoon,
            ];
        }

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
        ]);
    }
}
