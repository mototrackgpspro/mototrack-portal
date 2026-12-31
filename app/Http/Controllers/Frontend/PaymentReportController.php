<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: Payment report = the payments that were actually made (paid device plan orders), one row per payment.
 *  - Unpaid / due devices are not listed.
 *  - A device shared with several users is listed once per payment (by the customer who paid), not once per user.
 *  - Date filter (All / Today / Yesterday / Last 7 days / Custom) uses the date the payment was made.
 *  - "Valid until" is the expiry date that payment gave the device.
 *  - "Source" says where the money was taken: MotoTrack app / web (DGePay), Portal (admin, direct), or MyTeam
 *    (Amar Team office / field staff; saved by the device.renewed webhook in amar_team_payments).
 * All times are stored in Bangladesh time, so no conversion is needed.
 */
class PaymentReportController extends Controller
{
    /**
     * MotoTrack: MyTeam payments received by these accounts are shown as "By System" in the Received By column
     * (names compared without case and extra spaces).
     */
    const SYSTEM_RECEIVERS = ['Asadur Rahman'];

    public function index()
    {
        if ($this->user && $this->user->isSubAccount()) {
            abort(403, 'Billing and payment reports are managed by the main account.');
        }

        $search = trim(request('search_phrase', ''));
        $limit  = (int) request('limit', 25);

        if ($limit < 1 || $limit > 1000)
            $limit = 25;

        // ---- date range (Today / Yesterday / Last 7 Days / Custom); "all" = no date filter ----
        $range      = request('range', 'today'); // MotoTrack default: today
        $customerId = (int) request('customer_id', 0);
        $source     = trim((string) request('source', '')); // '' = all sources

        if (!in_array($range, ['all', 'today', 'yesterday', 'last7', 'custom']))
            $range = 'all';

        $today = Carbon::today();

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

        $rangeFrom = $fromDate->format('Y-m-d') . ' ' . $fromTime . ':00';
        $rangeTo   = $toDate->format('Y-m-d') . ' ' . $toTime . ':59';

        // the subscription of each order: payment gateway, transaction id and the expiry date it gave
        $latestSubscriptions = DB::table('subscriptions')
            ->select('order_id', DB::raw('MAX(id) as subscription_id'))
            ->groupBy('order_id');

        $query = DB::table('orders')
            ->join('devices', 'devices.id', '=', 'orders.entity_id')
            ->leftJoin('users', 'users.id', '=', 'orders.user_id')
            ->leftJoin('clients', 'clients.id', '=', 'users.client_id')
            ->leftJoin('device_plans', 'device_plans.id', '=', 'orders.plan_id')
            ->leftJoinSub($latestSubscriptions, 'ls', function ($join) {
                $join->on('ls.order_id', '=', 'orders.id');
            })
            ->leftJoin('subscriptions', 'subscriptions.id', '=', 'ls.subscription_id')
            // a payment taken by an Admin / National user (no DGePay) is saved with the receiver as the subscription user
            ->leftJoin('users as rcv', 'rcv.id', '=', 'subscriptions.user_id')
            ->leftJoin('clients as rcl', 'rcl.id', '=', 'rcv.client_id')
            ->where('orders.entity_type', 'device')
            ->whereNotNull('orders.paid_at')
            ->select(
                'orders.id as order_id',
                'orders.paid_at',
                'orders.price',
                'devices.id as device_id',
                'devices.name',
                'devices.plate_number',
                'devices.expiration_date as device_expiration',
                'users.id as user_id',
                'users.email as user_email',
                'users.phone_number as user_phone',
                'device_plans.title as plan_title',
                'subscriptions.gateway',
                'subscriptions.gateway_id',
                'subscriptions.expiration_date as valid_until',
                'rcv.email as receiver_email',
                'rcv.phone_number as receiver_phone',
                DB::raw("TRIM(CONCAT(COALESCE(rcl.first_name, ''), ' ', COALESCE(rcl.last_name, ''))) AS receiver_name"),
                DB::raw("TRIM(CONCAT(COALESCE(clients.first_name, ''), ' ', COALESCE(clients.last_name, ''))) AS customer_name")
            );

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('devices.name', 'LIKE', "%{$search}%")
                  ->orWhere('devices.plate_number', 'LIKE', "%{$search}%")
                  ->orWhere('devices.imei', 'LIKE', "%{$search}%")
                  ->orWhere('users.email', 'LIKE', "%{$search}%")
                  ->orWhere('users.phone_number', 'LIKE', "%{$search}%")
                  ->orWhere('subscriptions.gateway_id', 'LIKE', "%{$search}%");
            });
        }

        if ($range !== 'all') {
            $query->where('orders.paid_at', '>=', $rangeFrom)
                ->where('orders.paid_at', '<=', $rangeTo);
        }

        // admin sees every payment (and can pick a customer); other users see the payments for their own devices
        $isAdmin = $this->user->isAdmin() || $this->user->isNational();
        $ownerId = $isAdmin ? $customerId : (int) $this->user->id;

        if (!$isAdmin) {
            $customerId = 0;
        }

        if ($ownerId) {
            $query->where(function ($q) use ($ownerId) {
                $q->where('orders.user_id', $ownerId)
                  ->orWhereExists(function ($sub) use ($ownerId) {
                      $sub->select(DB::raw(1))
                          ->from('user_device_pivot')
                          ->whereColumn('user_device_pivot.device_id', 'devices.id')
                          ->where('user_device_pivot.user_id', $ownerId);
                  });
            });
        }

        $query->orderBy('orders.paid_at', 'desc')->orderBy('orders.id', 'desc');

        $rows = [];

        foreach ($query->get() as $row) {
            // bKash sandbox tests are not real money
            if (strpos((string) $row->gateway_id, 'TEST-') === 0) {
                continue;
            }

            $amount = (float) $row->price;

            $validUntil = $row->valid_until ?: $row->device_expiration;

            // direct payment = recorded by an Admin / National user without DGePay (transaction id MOTO-<order>-adm...)
            $direct = strpos((string) $row->gateway_id, '-adm') !== false;

            $rows[] = [
                'sort'          => (string) $row->paid_at,
                'source'        => $direct ? 'Portal (admin)' : (in_array($row->gateway, ['dgepay', 'bkash'], true) ? 'MotoTrack app / web' : ($row->gateway ? ucfirst($row->gateway) : 'Portal')),
                'order_id'      => (int) $row->order_id,
                'device_id'     => (int) $row->device_id,
                'name'          => $row->name,
                'plate_number'  => $row->plate_number,
                'customer_name' => $row->customer_name ?: ($row->user_email ?: ($row->user_phone ?: '-')),
                'user_id'       => (int) $row->user_id,
                'plan'          => $row->plan_title ?: '-',
                'paid_at'       => Carbon::parse($row->paid_at)->format('Y-m-d h:i A'),
                'valid_until'   => $this->dateOrDash($validUntil),
                'method'        => $direct ? 'Direct' : ($row->gateway === 'bkash' ? 'bKash' : ($row->gateway ? ucfirst($row->gateway) : '-')),
                // who took the payment: only for direct payments (Admin / National); DGePay payments are online
                'received_by'   => $direct ? ($row->receiver_name ?: ($row->receiver_email ?: ($row->receiver_phone ?: 'Admin'))) : '-',
                'transaction'   => $row->gateway_id ?: '-',
                'amount'        => number_format($amount, 2),
                'amount_raw'    => $amount,
            ];
        }

        // payments taken in MyTeam (Amar Team): same filters, listed with the portal's own payments
        foreach ($this->myTeamPayments($search, $range, $rangeFrom, $rangeTo, $ownerId) as $row) {
            $rows[] = $row;
        }

        // Source dropdown: the usual sources plus any other source found in this date range / customer / search
        $sources = collect(['MotoTrack app / web', 'Mobile_ipn', 'Portal (admin)', 'MyTeam'])
            ->merge(array_column($rows, 'source'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($source !== '' && !in_array($source, $sources, true)) {
            $sources[] = $source;
        }

        // Source filter
        if ($source !== '') {
            $rows = array_values(array_filter($rows, function ($row) use ($source) {
                return $row['source'] === $source;
            }));
        }

        // totals of the filtered payments (all pages)
        $totalPaidAmount = array_sum(array_column($rows, 'amount_raw'));

        // newest first, whatever the source
        usort($rows, function ($a, $b) {
            return strcmp($b['sort'], $a['sort']);
        });

        $total       = count($rows);
        $paymentsCount = $total;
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

        // Customer dropdown (admin only): EVERY customer, not only those who paid in the portal -
        // payments taken in MyTeam are in amar_team_payments, so those customers were missing from the list.
        // Picking a customer filters both sources by his devices (see $ownerId above).
        $customers = !$isAdmin ? collect() : DB::table('users')
            ->leftJoin('clients', 'clients.id', '=', 'users.client_id')
            ->where('users.group_id', \Tobuli\Services\PermissionService::GROUP_USER)
            ->select(
                'users.id',
                'users.email',
                'users.phone_number',
                DB::raw("TRIM(CONCAT(COALESCE(clients.first_name, ''), ' ', COALESCE(clients.last_name, ''))) AS name")
            )
            ->get()
            ->map(function ($user) {
                $name  = trim(preg_replace('/\s+/', ' ', (string) $user->name));
                $phone = trim((string) $user->phone_number);
                $label = $name ?: ($user->email ?: $phone);
                // many customers share a name: show the phone too
                if ($name && $phone !== '') $label .= ' (' . $phone . ')';

                return ['id' => (int) $user->id, 'label' => $label, 'search' => trim($phone . ' ' . $user->email)];
            })
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $filter = [
            'range'       => $range,
            'customer_id' => $customerId,
            'source'      => $source,
            'from_day'    => $fromDate->format('d'),
            'from_month'  => $fromDate->format('m'),
            'from_year'   => $fromDate->format('Y'),
            'from_time'   => $fromTime,
            'to_day'      => $toDate->format('d'),
            'to_month'    => $toDate->format('m'),
            'to_year'     => $toDate->format('Y'),
            'to_time'     => $toTime,
        ];

        // plans are charged in Bangladesh Taka (DGePay)
        $currency    = '৳';
        $generatedAt = date('d M Y h:i A');

        return view('admin::Reports.payment_report')->with(compact(
            'items', 'search', 'totalPaidAmount', 'paymentsCount',
            'customers', 'filter', 'currency', 'generatedAt', 'isAdmin', 'sources'
        ));
    }

    /**
     * Rows of amar_team_payments (one per MyTeam payment push = one device) in the shape of the report rows.
     */
    private function myTeamPayments(string $search, string $range, string $rangeFrom, string $rangeTo, int $ownerId): array
    {
        if (! Schema::hasTable('amar_team_payments')) {
            return [];
        }

        $query = DB::table('amar_team_payments as atp')
            ->leftJoin('devices', 'devices.id', '=', 'atp.device_id')
            ->select('atp.*', 'devices.name as device_name', 'devices.plate_number');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('devices.name', 'LIKE', "%{$search}%")
                  ->orWhere('devices.plate_number', 'LIKE', "%{$search}%")
                  ->orWhere('atp.imei', 'LIKE', "%{$search}%")
                  ->orWhere('atp.customer_name', 'LIKE', "%{$search}%")
                  ->orWhere('atp.customer_code', 'LIKE', "%{$search}%")
                  ->orWhere('atp.reference', 'LIKE', "%{$search}%");
            });
        }

        if ($range !== 'all') {
            $query->where('atp.paid_at', '>=', $rangeFrom)
                ->where('atp.paid_at', '<=', $rangeTo);
        }

        // a customer only sees the payments of his own devices
        if ($ownerId) {
            $query->whereExists(function ($sub) use ($ownerId) {
                $sub->select(DB::raw(1))
                    ->from('user_device_pivot')
                    ->whereColumn('user_device_pivot.device_id', 'atp.device_id')
                    ->where('user_device_pivot.user_id', $ownerId);
            });
        }

        $rows = [];

        foreach ($query->get() as $row) {
            $rows[] = [
                'sort'          => (string) $row->paid_at,
                'source'        => 'MyTeam',
                'order_id'      => 0,
                'device_id'     => (int) $row->device_id,
                'name'          => $row->device_name ?: $row->imei,
                'plate_number'  => $row->plate_number,
                'customer_name' => $row->customer_name ?: '-',
                'user_id'       => 0,
                'plan'          => $row->period ? 'Bill: ' . $row->period : '-',
                'paid_at'       => $row->paid_at ? Carbon::parse($row->paid_at)->format('Y-m-d h:i A') : '-',
                'valid_until'   => $this->dateOrDash($row->valid_until),
                'method'        => $row->method ?: 'MyTeam',
                'received_by'   => $this->receiverName($row->received_by),
                'transaction'   => $row->reference ?: '-',
                'amount'        => number_format((float) $row->amount, 2),
                'amount_raw'    => (float) $row->amount,
            ];
        }

        return $rows;
    }

    /**
     * Received By of a MyTeam payment, "-" when empty. Every name in SYSTEM_RECEIVERS becomes "By System", also inside
     * a list ("Asadur Rahman, Rahim" -> "By System, Rahim") when one MyTeam payment covered several bills.
     */
    private function receiverName($names): string
    {
        $system = array_map(function ($n) {
            return mb_strtolower(preg_replace('/\s+/u', ' ', trim($n)));
        }, self::SYSTEM_RECEIVERS);

        $out = [];

        foreach (explode(',', (string) $names) as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', $name));

            if ($name === '') {
                continue;
            }

            $out[] = in_array(mb_strtolower($name), $system, true) ? 'By System' : $name;
        }

        return $out ? implode(', ', array_values(array_unique($out))) : '-';
    }

    private function dateOrDash($value): string
    {
        if (empty($value) || strpos((string) $value, '0000-00-00') === 0) {
            return '-';
        }

        return Carbon::parse($value)->format('Y-m-d');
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
