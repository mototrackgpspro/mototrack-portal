<?php

namespace App\Http\Controllers\Frontend;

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
        $search = trim(request('search_phrase', ''));
        $status = request('status', 'all');
        $month  = request('month', '');
        $limit  = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        $now = Carbon::now();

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
                'users.id as user_id',
                'users.email as user_email',
                DB::raw("CONCAT(COALESCE(clients.first_name, ''), ' ', COALESCE(clients.last_name, '')) AS customer_name"),
                'paid_order.paid_at',
                'latest_order.price'
            )
            ->groupBy('devices.id', 'devices.name', 'devices.plate_number', 'devices.expiration_date', 'users.id', 'users.email');

        if ($search) {
            $devicesQuery->where(function ($q) use ($search) {
                $q->where('devices.name', 'LIKE', "%{$search}%")
                  ->orWhere('devices.plate_number', 'LIKE', "%{$search}%")
                  ->orWhere('users.email', 'LIKE', "%{$search}%");
            });
        }

        if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $monthStart = Carbon::parse($month . '-01')->startOfMonth();
            $monthEnd   = $monthStart->copy()->endOfMonth();

            $devicesQuery->where(function ($q) use ($monthStart, $monthEnd) {
                $q->where('latest_order.created_at', '>=', $monthStart)
                  ->where('latest_order.created_at', '<=', $monthEnd)
                  ->orWhereNull('latest_order.id');
            });
        }

        $devicesQuery->orderBy('devices.name', 'asc');

        $allItems = $devicesQuery->get();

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

            if ($status !== 'all' && $status !== $paymentStatus) {
                continue;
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
                'customer_name'   => trim($row->customer_name) ?: $row->user_email,
                'user_id'         => (int) $row->user_id,
                'expiration_date' => $expirationDate ? $expirationDate->format('Y-m-d') : '-',
                'payment_status'  => $paymentStatus,
                'last_payment'    => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d') : '-',
                'amount'          => $amount ? number_format($amount, 2) : '-',
                'is_expired'      => $isExpired,
                'is_expiring_soon'=> $isExpiringSoon,
            ];
        }

        $total       = count($rows);
        $currentPage = Paginator::resolveCurrentPage();
        $offset      = ($currentPage - 1) * $limit;
        $paginated   = array_slice($rows, $offset, $limit);

        $items = new LengthAwarePaginator(
            $paginated,
            $total,
            $limit,
            $currentPage,
            ['path' => route('reports.payment_report')]
        );

        $months = [];
        $year   = Carbon::now()->year;
        for ($number = 1; $number <= 12; $number++) {
            $date = Carbon::create($year, $number, 1);
            $months[] = [
                'value' => $date->format('Y-m'),
                'label' => $date->format('M Y'),
            ];
        }

        return view('admin::Reports.payment_report')->with(compact(
            'items', 'months', 'month', 'status', 'search',
            'totalPaidAmount', 'totalDueAmount'
        ));
    }
}
