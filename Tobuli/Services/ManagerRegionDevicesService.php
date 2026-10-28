<?php

namespace Tobuli\Services;

use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;
use Tobuli\Entities\SubRegion;
use Tobuli\Entities\User;

/**
 * MotoTrack: a Manager (group 3) sees every vehicle of his region.
 *
 * A region's vehicles are the vehicles of its users: every account except admins whose region is the region, or whose
 * sub region belongs to it. That is the same set the map's Account List counts under the region, so the manager's
 * device count and the region's count match.
 *
 * Vehicles are only added to the manager, never removed (a vehicle picked by hand in the user form stays).
 * Used when a user is saved (Admin -> Users add / edit) and every few minutes by `managers:sync-region-devices`,
 * so a vehicle added to a region customer later also reaches the manager.
 */
class ManagerRegionDevicesService
{
    const ADMIN_GROUP = 1;
    const MANAGER_GROUP = 3;

    /** The region of a user: his own, or the one of his sub region. Null when he has neither. */
    public function regionIdOf(User $user): ?int
    {
        if ($user->region_id) {
            return (int) $user->region_id;
        }

        if ($user->sub_region_id) {
            $regionId = SubRegion::where('id', $user->sub_region_id)->value('region_id');

            return $regionId ? (int) $regionId : null;
        }

        return null;
    }

    /** Ids of the region's accounts (admins left out), as the Account List groups them. */
    public function regionUserIds(int $regionId): array
    {
        $subRegionIds = SubRegion::where('region_id', $regionId)->pluck('id')->all();

        return DB::table('users')
            ->where('group_id', '!=', self::ADMIN_GROUP)
            ->where(function ($query) use ($regionId, $subRegionIds) {
                $query->where('region_id', $regionId);

                if ($subRegionIds) {
                    $query->orWhereIn('sub_region_id', $subRegionIds);
                }
            })
            ->pluck('id')
            ->map('intval')
            ->all();
    }

    /**
     * Link every vehicle of the manager's region to him.
     * @return int How many vehicles were added
     */
    public function syncManager(?User $manager): int
    {
        if (!$manager || (int) $manager->group_id !== self::MANAGER_GROUP) {
            return 0;
        }

        $regionId = $this->regionIdOf($manager);

        if (!$regionId) {
            return 0;
        }

        $userIds = array_values(array_diff($this->regionUserIds($regionId), [(int) $manager->id]));

        if (!$userIds) {
            return 0;
        }

        $regionDeviceIds = DB::table('user_device_pivot')
            ->whereIn('user_id', $userIds)
            ->distinct()
            ->pluck('device_id')
            ->map('intval')
            ->all();

        $linkedDeviceIds = DB::table('user_device_pivot')
            ->where('user_id', $manager->id)
            ->pluck('device_id')
            ->map('intval')
            ->all();

        $newDeviceIds = array_values(array_diff($regionDeviceIds, $linkedDeviceIds));

        if (!$newDeviceIds) {
            return 0;
        }

        $manager->devices()->syncWithoutDetaching($newDeviceIds);

        // the same as a vehicle picked in the user form: the manager also gets the vehicle's alerts
        $deviceUsers = app(DeviceUsersService::class);

        Device::whereIn('id', $newDeviceIds)->get()->each(function ($device) use ($deviceUsers, $manager) {
            $deviceUsers->syncAlerts($device, $manager->id);
        });

        return count($newDeviceIds);
    }

    /**
     * Every manager that has a region or a sub region.
     * @return int How many vehicles were added in total
     */
    public function syncAllManagers(): int
    {
        $added = 0;

        User::where('group_id', self::MANAGER_GROUP)
            ->where(function ($query) {
                $query->whereNotNull('region_id')->orWhereNotNull('sub_region_id');
            })
            ->orderBy('id')
            ->get()
            ->each(function (User $manager) use (&$added) {
                $added += $this->syncManager($manager);
            });

        return $added;
    }
}
