<?php

namespace Tobuli\Services;

use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\User;

/**
 * Short per-device payment links for SMS, e.g. https://mototrack24.com/p/1d-3fa9c2e1
 *
 * The code is "<device id in base36>-<8 char signature>" signed with APP_KEY, so it cannot be
 * guessed or changed to another device. No database table is needed; the amount is taken from
 * the device plan when the link is opened, so an old link always shows the current price.
 */
class PaymentLinkService
{
    public function url(Device $device): string
    {
        return rtrim(config('app.url'), '/') . '/p/' . $this->code($device->id);
    }

    public function code(int $deviceId): string
    {
        return base_convert((string) $deviceId, 10, 36) . '-' . $this->sign($deviceId);
    }

    public function resolve(string $code): ?Device
    {
        if (!preg_match('/^([0-9a-z]{1,10})-([0-9a-f]{8})$/', strtolower(trim($code)), $m)) {
            return null;
        }

        $deviceId = (int) base_convert($m[1], 36, 10);

        if ($deviceId <= 0 || !hash_equals($this->sign($deviceId), $m[2])) {
            return null;
        }

        return Device::find($deviceId);
    }

    /**
     * Plan to renew with: the device's current plan if still available for it, otherwise the cheapest available plan.
     */
    public function planFor(Device $device): ?DevicePlan
    {
        $currentId = $device->plans()->pluck('device_plans.id')->first();

        if ($currentId) {
            $plan = DevicePlan::active()->forDevice($device)->where('device_plans.id', $currentId)->first();
            if ($plan) {
                return $plan;
            }
        }

        return DevicePlan::active()->forDevice($device)->orderBy('price')->first();
    }

    /**
     * The customer the payment is recorded for (first non-admin user of the device).
     */
    public function payer(Device $device): ?User
    {
        $users = $device->users()->get();

        return $users->first(function ($u) { return !$u->isAdmin(); }) ?: $users->first();
    }

    private function sign(int $deviceId): string
    {
        return substr(hash_hmac('sha256', 'paylink:' . $deviceId, (string) config('app.key')), 0, 8);
    }
}
