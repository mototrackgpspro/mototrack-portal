<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;

/**
 * Due Report: only devices that are "Due" (unpaid, not expired) or
 * "Expiring Soon" (expire within the chosen number of days).
 * Uses the same status rules as PaymentReportController.
 */
class DueReportController extends Controller
{
    public function index()
    {
        if ($this->user && $this->user->isSubAccount()) {
            abort(403, 'Billing and due reports are managed by the main account.');
        }

        $search     = trim(request('search_phrase', ''));
        $status     = request('status', 'all');            // all | due | expiring_soon
        $days       = (int) request('days', 30);           // "expiring soon" window
        $limit      = (int) request('limit', 25);
        $customerId = (int) request('customer_id', 0);

        if (!in_array($status, ['all', 'due', 'expiring_soon']))
            $status = 'all';

        if (!in_array($days, [7, 15, 30, 60]))
            $days = 30;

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
                'latest_order.price',
                'latest_order.created_at as order_date'
            )
            ->groupBy('devices.id', 'devices.name', 'devices.plate_number', 'devices.expiration_date', 'users.id', 'users.email');

        // expired devices are never part of this report
        $devicesQuery->where(function ($q) use ($now) {
            $q->whereNull('devices.expiration_date')
              ->orWhere('devices.expiration_date', '>=', \Tobuli\Entities\Device::expiredBefore($now)); // 12 PM rule
        });

        if ($search) {
            $devicesQuery->where(function ($q) use ($search) {
                $q->where('devices.name', 'LIKE', "%{$search}%")
                  ->orWhere('devices.plate_number', 'LIKE', "%{$search}%")
                  ->orWhere('users.email', 'LIKE', "%{$search}%");
            });
        }

        // admin sees everyone (and can pick a customer); other users see only their own devices
        $isAdmin = $this->user->isAdmin() || $this->user->isNational();

        if (!$isAdmin) {
            $customerId = 0;
            $devicesQuery->where('users.id', $this->user->id);
        } elseif ($customerId) {
            $devicesQuery->where('users.id', $customerId);
        }

        $allItems = $devicesQuery->get();

        $rows = [];
        $dueCount = 0;
        $dueAmount = 0;
        $soonCount = 0;
        $soonAmount = 0;

        foreach ($allItems as $row) {
            // MotoTrack: a device expires at 12 PM (BD) on its expiry date
            $expirationDate = $row->expiration_date ? \Tobuli\Entities\Device::expiryMoment($row->expiration_date) : null;

            if ($expirationDate && $expirationDate->lt($now))
                continue; // expired

            $daysLeft       = $expirationDate ? (int) $now->diffInDays($expirationDate) : null;
            $isExpiringSoon = $expirationDate && $daysLeft <= $days;
            $isPaid         = !is_null($row->paid_at);

            if ($isExpiringSoon) {
                $paymentStatus = 'expiring_soon';
            } elseif (!$isPaid) {
                $paymentStatus = 'due';
            } else {
                continue; // paid and not expiring soon -> not in this report
            }

            if ($status !== 'all' && $status !== $paymentStatus)
                continue;

            $amount = $row->price ? (float) $row->price : 0;

            if ($paymentStatus === 'due') {
                $dueCount++;
                $dueAmount += $amount;
            } else {
                $soonCount++;
                $soonAmount += $amount;
            }

            $rows[] = [
                'device_id'       => (int) $row->id,
                'name'            => $row->name,
                'plate_number'    => $row->plate_number,
                'customer_name'   => trim($row->customer_name) ?: $row->user_email,
                'user_id'         => (int) $row->user_id,
                'expiration_ts'   => $expirationDate ? $expirationDate->timestamp : PHP_INT_MAX,
                'expiration_date' => $expirationDate ? $expirationDate->format('Y-m-d') : '-',
                'days_left'       => $daysLeft,
                'payment_status'  => $paymentStatus,
                'last_payment'    => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d') : '-',
                'amount'          => $amount ? number_format($amount, 2) : '-',
            ];
        }

        // soonest expiry first, devices without an expiry date last
        usort($rows, function ($a, $b) {
            return [$a['expiration_ts'], $a['name']] <=> [$b['expiration_ts'], $b['name']];
        });

        $total       = count($rows);
        $currentPage = Paginator::resolveCurrentPage();
        $offset      = ($currentPage - 1) * $limit;
        $paginated   = array_slice($rows, $offset, $limit);

        $items = new LengthAwarePaginator(
            $paginated,
            $total,
            $limit,
            $currentPage,
            ['path' => route('reports.due_report')]
        );

        $items->appends(request()->except('page'));

        // customers that have devices (Customer dropdown, admin only)
        $customers = !$isAdmin ? collect() : DB::table('users')
            ->join('user_device_pivot', 'users.id', '=', 'user_device_pivot.user_id')
            ->leftJoin('clients', 'clients.id', '=', 'users.client_id')
            ->select(
                'users.id',
                'users.email',
                DB::raw("TRIM(CONCAT(COALESCE(clients.first_name, ''), ' ', COALESCE(clients.last_name, ''))) AS name")
            )
            ->distinct()
            ->orderBy('users.email')
            ->get()
            ->map(function ($user) {
                return ['id' => (int) $user->id, 'label' => $user->name ?: $user->email];
            })
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $currency    = settings('currency.symbol') ?: '৳';
        $generatedAt = \Formatter::time()->convert(date('Y-m-d H:i:s'), 'd M Y h:i A');

        return view('admin::Reports.due_report')->with(compact(
            'items', 'status', 'search', 'days', 'customerId',
            'dueCount', 'dueAmount', 'soonCount', 'soonAmount',
            'customers', 'currency', 'generatedAt', 'isAdmin'
        ));
    }
}
