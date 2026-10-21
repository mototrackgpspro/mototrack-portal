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

        // ---- date range (Today / Yesterday / Last 7 Days / Custom); "all" = no date filter ----
        $range      = request('range', 'all');
        $customerId = (int) request('customer_id', 0);

        $today = Carbon::parse(\Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d'));

        switch ($range) {
            case 'today':
                $fromDate = $today->copy();
                $toDate   = $today->copy();
                $fromTime = '00:00';
                $toTime   = '23:59';
                break;
            case 'yesterday':
                $fromDate = $today->copy()->subDay();
                $toDate   = $today->copy()->subDay();
                $fromTime = '00:00';
                $toTime   = '23:59';
                break;
            case 'last7':
                $fromDate = $today->copy()->subDays(6);
                $toDate   = $today->copy();
                $fromTime = '00:00';
                $toTime   = '23:59';
                break;
            default:
                $fromDate = $this->dateFromParts('from', $today->copy()->startOfMonth());
                $toDate   = $this->dateFromParts('to', $today->copy());
                $fromTime = $this->timeParam('from_time', '00:00');
                $toTime   = $this->timeParam('to_time', '23:59');
        }

        if (!in_array($range, ['all', 'today', 'yesterday', 'last7', 'custom']))
            $range = 'all';

        $rangeFrom = $fromDate->format('Y-m-d') . ' ' . $fromTime . ':00';
        $rangeTo   = $toDate->format('Y-m-d') . ' ' . $toTime . ':59';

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

        // same rule as the month filter: devices whose latest order falls in the range, plus devices with no order yet
        if ($range !== 'all') {
            $utcFrom = \Formatter::time()->reverse($rangeFrom);
            $utcTo   = \Formatter::time()->reverse($rangeTo);

            $devicesQuery->where(function ($q) use ($utcFrom, $utcTo) {
                $q->where(function ($q) use ($utcFrom, $utcTo) {
                    $q->where('latest_order.created_at', '>=', $utcFrom)
                      ->where('latest_order.created_at', '<=', $utcTo);
                })->orWhereNull('latest_order.id');
            });
        }

        // admin sees everyone (and can pick a customer); other users see only their own devices
        $isAdmin = $this->user->isAdmin();

        if (!$isAdmin) {
            $customerId = 0;
            $devicesQuery->where('users.id', $this->user->id);
        } elseif ($customerId) {
            $devicesQuery->where('users.id', $customerId);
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
                'payment_date'    => $row->order_date ? Carbon::parse($row->order_date)->format('Y-m-d') : '-',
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

        // keep the filters on the pagination links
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

        $filter = [
            'range'       => $range,
            'customer_id' => $customerId,
            'from_day'    => $fromDate->format('d'),
            'from_month'  => $fromDate->format('m'),
            'from_year'   => $fromDate->format('Y'),
            'from_time'   => $fromTime,
            'to_day'      => $toDate->format('d'),
            'to_month'    => $toDate->format('m'),
            'to_year'     => $toDate->format('Y'),
            'to_time'     => $toTime,
        ];

        $currency    = settings('currency.symbol') ?: '৳';
        $generatedAt = \Formatter::time()->convert(date('Y-m-d H:i:s'), 'd M Y H:i');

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
            'totalPaidAmount', 'totalDueAmount',
            'customers', 'filter', 'currency', 'generatedAt', 'isAdmin'
        ));
    }

    /**
     * Date from the Date / Month / Year dropdowns ({prefix}_day, {prefix}_month, {prefix}_year).
     */
    private function dateFromParts(string $prefix, Carbon $default): Carbon
    {
        $day   = (int) request($prefix . '_day', 0);
        $month = (int) request($prefix . '_month', 0);
        $year  = (int) request($prefix . '_year', 0);

        if (!$day || !$month || !$year || $year < 2000 || $year > 2100 || $month > 12)
            return $default;

        // 31 February -> last day of February
        $day = min($day, Carbon::create($year, $month, 1)->daysInMonth);

        return Carbon::create($year, $month, $day)->startOfDay();
    }

    private function timeParam(string $key, string $default): string
    {
        $value = (string) request($key, $default);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $default;
    }
}
