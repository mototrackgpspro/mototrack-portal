<?php

namespace Staff;

use Carbon\Carbon;
use Tobuli\Entities\Device;

/**
 * Turns devices into simple table rows for the staff pages.
 */
class VehicleRows
{
    public static function build($devices, Scope $scope): array
    {
        $ids = $devices->pluck('id')->map('intval')->all();
        $paid = array_flip($scope->paidThisMonth($ids));
        $owners = $scope->ownersOf($ids);

        $rows = [];

        foreach ($devices as $device) {
            $rows[] = self::row($device, isset($paid[(int) $device->id]), $owners[$device->id] ?? null);
        }

        return $rows;
    }

    public static function row(Device $device, bool $paid, $owner = null): array
    {
        $status = 'offline';
        try {
            $status = $device->getStatus();
        } catch (\Throwable $e) {}

        $expires = $device->expiration_date;
        $hasExpiry = !empty($expires) && substr((string) $expires, 0, 4) !== '0000';

        $plan = 'Unlimited';
        if ($hasExpiry) {
            $exp = Device::expiryMoment($expires); // 12 PM (BD) on the expiry date
            if ($exp->isPast()) {
                $plan = 'Expired';
            } elseif ($exp->lte(now()->addDays(7))) {
                $plan = 'Expiring Soon';
            } else {
                $plan = 'Active';
            }
        }

        $lastConnection = optional($device->traccar)->server_time;

        return [
            'id'          => (int) $device->id,
            'name'        => $device->name,
            'imei'        => $device->imei,
            'sim'         => $device->sim_number ?: '-',
            'plate'       => $device->plate_number ?: '-',
            'active'      => (bool) $device->active,
            'status'      => $status,
            'online'      => in_array($status, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK], true),
            'last'        => $lastConnection && substr((string) $lastConnection, 0, 4) !== '0000' ? self::human($lastConnection) : 'Not connected',
            'expiry'      => $hasExpiry ? self::human($expires) : 'Unlimited',
            'plan_status' => $plan,
            'paid'        => $paid,
            'owner_id'    => $owner ? (int) $owner->id : null,
            'owner'       => $owner ? ($owner->email ?: ('#' . $owner->id)) : '-',
            'owner_phone' => $owner ? ($owner->phone_number ?: '-') : '-',
            'icon'        => optional($device->icon)->path,
        ];
    }

    private static function human($time): string
    {
        try {
            return \Formatter::time()->human($time);
        } catch (\Throwable $e) {
            return (string) $time;
        }
    }
}
