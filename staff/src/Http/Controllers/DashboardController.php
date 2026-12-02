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
            // 12 PM rule (Device::expiredBefore()): not expired yet, expires within 7 days
            ->where('expiration_date', '>=', \Tobuli\Entities\Device::expiredBefore())
            ->where('expiration_date', '<', \Tobuli\Entities\Device::expiredBefore(now()->addDays(7)))
            ->count() : 0;

        $expired = $deviceIds ? DB::table('devices')
            ->whereIn('id', $deviceIds)
            ->whereNotNull('expiration_date')
            ->where('expiration_date', '!=', '0000-00-00 00:00:00')
            ->where('expiration_date', '<', \Tobuli\Entities\Device::expiredBefore())
            ->count() : 0;

        $collectedThisMonth = $deviceIds ? (float) DB::table('orders')
            ->where('entity_type', 'device')
            ->whereIn('entity_id', $deviceIds)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [now()->startOfMonth()->format('Y-m-d H:i:s'), now()->endOfMonth()->format('Y-m-d H:i:s')])
            ->sum('price') : 0;

        return view('staff::dashboard', [
            'region'       => $this->scope->regionTitle(),
            'hasRegion'    => $this->scope->hasScope(),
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
