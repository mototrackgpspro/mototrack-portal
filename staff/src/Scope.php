<?php

namespace Staff;

use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;
use Tobuli\Entities\User;

/**
 * What a staff user is allowed to see.
 *
 *  Regional Head: all customers (normal users) of his region and their vehicles.
 *  Sales:         only DUE customers of his region (customers with at least one vehicle
 *                 that has no paid order in the current month - same "Due" rule as the
 *                 admin Devices list) and their vehicles.
 *
 * A staff user without a region sees nothing.
 */
class Scope
{
    const CUSTOMER_GROUP = 2;

    /** @var User */
    protected $staff;

    protected $cache = [];

    public function __construct(User $staff)
    {
        $this->staff = $staff;
    }

    public function staff(): User
    {
        return $this->staff;
    }

    /** National: sees every region. */
    public function isNational(): bool
    {
        return Roles::isNational($this->staff);
    }

    /** True when the user has something to see (a region, or National). */
    public function hasScope(): bool
    {
        return $this->isNational() || (bool) $this->regionId();
    }

    public function regionId(): ?int
    {
        return $this->staff->region_id ? (int) $this->staff->region_id : null;
    }

    public function regionTitle(): string
    {
        if ($this->isNational()) {
            return 'All regions';
        }

        return optional($this->staff->region)->title ?? '';
    }

    public function isSales(): bool
    {
        return Roles::isSales($this->staff);
    }

    /* ------------------------------------------------------------ */
    /* Customers                                                     */
    /* ------------------------------------------------------------ */

    /** Customer ids of the region (every customer, before the Sales "due only" filter). */
    public function regionCustomerIds(): array
    {
        return $this->remember('region_customers', function () {
            if ($this->isNational()) {
                return DB::table('users')
                    ->where('group_id', self::CUSTOMER_GROUP)
                    ->pluck('id')->map('intval')->all();
            }

            if (!$this->regionId()) {
                return [];
            }

            return DB::table('users')
                ->where('group_id', self::CUSTOMER_GROUP)
                ->where('region_id', $this->regionId())
                ->pluck('id')->map('intval')->all();
        });
    }

    /** Customer ids this staff user may see. */
    public function customerIds(): array
    {
        return $this->remember('customers', function () {
            $ids = $this->regionCustomerIds();

            if (!$this->isSales() || !$ids) {
                return $ids;
            }

            $due = $this->dueDeviceIds($this->devicesOfCustomers($ids));

            if (!$due) {
                return [];
            }

            return DB::table('user_device_pivot')
                ->whereIn('device_id', $due)
                ->whereIn('user_id', $ids)
                ->distinct()
                ->pluck('user_id')->map('intval')->all();
        });
    }

    public function customersQuery()
    {
        return User::query()->whereIn('users.id', $this->customerIds() ?: [0]);
    }

    public function canSeeCustomer($id): bool
    {
        return in_array((int) $id, $this->customerIds(), true);
    }

    /* ------------------------------------------------------------ */
    /* Vehicles                                                      */
    /* ------------------------------------------------------------ */

    /** Device ids this staff user may see (vehicles of the visible customers). */
    public function deviceIds(): array
    {
        return $this->remember('devices', function () {
            if ($this->isNational()) {
                // every vehicle in the system
                return DB::table('devices')->pluck('id')->map('intval')->all();
            }

            return $this->devicesOfCustomers($this->customerIds());
        });
    }

    public function devicesQuery()
    {
        return Device::query()->whereIn('devices.id', $this->deviceIds() ?: [0]);
    }

    public function canSeeDevice($id): bool
    {
        return in_array((int) $id, $this->deviceIds(), true);
    }

    public function devicesOfCustomers(array $customerIds): array
    {
        if (!$customerIds) {
            return [];
        }

        return DB::table('user_device_pivot')
            ->whereIn('user_id', $customerIds)
            ->distinct()
            ->pluck('device_id')->map('intval')->all();
    }

    /** [device_id => customer User] - the region customer each vehicle belongs to. */
    public function ownersOf(array $deviceIds): array
    {
        if (!$deviceIds) {
            return [];
        }

        $rows = DB::table('user_device_pivot')
            ->whereIn('device_id', $deviceIds)
            ->whereIn('user_id', $this->customerIds() ?: [0])
            ->orderBy('user_id')
            ->get(['device_id', 'user_id']);

        $users = User::whereIn('id', $rows->pluck('user_id')->unique()->all() ?: [0])->get()->keyBy('id');

        $owners = [];
        foreach ($rows as $row) {
            if (!isset($owners[$row->device_id]) && $users->has($row->user_id)) {
                $owners[$row->device_id] = $users->get($row->user_id);
            }
        }

        return $owners;
    }

    /* ------------------------------------------------------------ */
    /* Payment status (same rule as the admin Devices list)          */
    /* ------------------------------------------------------------ */

    /** Device ids (from $deviceIds) that have a paid order in the current month. */
    public function paidThisMonth(array $deviceIds): array
    {
        if (!$deviceIds) {
            return [];
        }

        return DB::table('orders')
            ->where('entity_type', 'device')
            ->whereIn('entity_id', $deviceIds)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [
                now()->startOfMonth()->format('Y-m-d H:i:s'),
                now()->endOfMonth()->format('Y-m-d H:i:s'),
            ])
            ->distinct()
            ->pluck('entity_id')->map('intval')->all();
    }

    public function dueDeviceIds(array $deviceIds): array
    {
        return array_values(array_diff($deviceIds, $this->paidThisMonth($deviceIds)));
    }

    protected function remember(string $key, callable $fn)
    {
        if (!array_key_exists($key, $this->cache)) {
            $this->cache[$key] = $fn();
        }

        return $this->cache[$key];
    }
}
