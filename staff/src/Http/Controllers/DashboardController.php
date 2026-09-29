<?php

namespace Staff\Http\Controllers;

use Illuminate\Support\Facades\DB;

class DashboardController extends BaseController
{
    public function index()
    {
        $deviceIds = $this->scope->deviceIds();
        $due = $this->scope->dueDeviceIds($deviceIds);

        $expiringSoon = $deviceIds ? DB::table('devices')
            ->whereIn('id', $deviceIds)
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->whereBetween('expiration_date', [now()->format('Y-m-d H:i:s'), now()->addDays(7)->format('Y-m-d H:i:s')])
            ->count() : 0;

        $expired = $deviceIds ? DB::table('devices')
            ->whereIn('id', $deviceIds)
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '<', now()->format('Y-m-d H:i:s'))
            ->count() : 0;

        $collectedThisMonth = $deviceIds ? (float) DB::table('orders')
            ->where('entity_type', 'device')
            ->whereIn('entity_id', $deviceIds)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [now()->startOfMonth()->format('Y-m-d H:i:s'), now()->endOfMonth()->format('Y-m-d H:i:s')])
            ->sum('price') : 0;

        return view('staff::dashboard', [
            'region'       => $this->scope->regionTitle(),
            'hasRegion'    => (bool) $this->scope->regionId(),
            'customers'    => count($this->scope->customerIds()),
            'vehicles'     => count($deviceIds),
            'due'          => count($due),
            'expiringSoon' => $expiringSoon,
            'expired'      => $expired,
            'collected'    => round($collectedThisMonth, 2),
            'currency'     => settings('currency.symbol'),
        ]);
    }
}
