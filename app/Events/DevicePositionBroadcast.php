<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Cache;
use Tobuli\Entities\Device;
use Tobuli\Entities\User;

/**
 * Live position push for the mobile app / live map.
 *
 * Published through the Redis broadcaster to every user who can see the device in the app, room md5('user_<id>')
 * (the same rooms the web panel already joins). socket/socket.js forwards it to the
 * connected clients as the `position` event.
 *
 * Payload: {"id":4,"lat":24.4753,"lng":90.0601,"speed":26,"course":321,"online":"online","timestamp":1790493116}
 */
class DevicePositionBroadcast extends Event implements ShouldBroadcastNow
{
    /** @var array */
    public $payload;

    /** @var string[] */
    protected $rooms;

    public function __construct(Device $device)
    {
        $traccar = $device->traccar;

        $time = $traccar->time ?? $traccar->server_time ?? null;
        $timestamp = ($time && substr((string) $time, 0, 4) !== '0000') ? strtotime($time) : time();

        $this->payload = [
            'id'        => (int) $device->id,
            'lat'       => (float) $traccar->lastValidLatitude,
            'lng'       => (float) $traccar->lastValidLongitude,
            'speed'     => (int) round((float) $device->getSpeed()),
            'course'    => (int) round((float) $traccar->course),
            'online'    => $device->getStatus(),
            'timestamp' => $timestamp ?: time(),
        ];

        $this->rooms = self::roomsFor($device);
    }

    /**
     * The rooms of everyone who sees this device in the app (the same rule as User::apiDevices()): the users it is
     * assigned to, the manager above each of them, the account that created it, and every Admin, Supervisor and
     * National user. Without this a National or Manager user, who sees the device by role and not by assignment,
     * would never get its live position. Worked out at most once a minute per device (this runs for every position).
     *
     * @return string[]
     */
    protected static function roomsFor(Device $device)
    {
        $userIds = Cache::remember('position_room_users:' . $device->id, 60, function () use ($device) {
            $assigned = $device->users()->pluck('users.id')->all();

            $managers = $assigned
                ? User::whereIn('id', $assigned)->whereNotNull('manager_id')->pluck('manager_id')->all()
                : [];

            $global = User::whereIn('group_id', [1, 6, 9])->pluck('id')->all();

            // Regional Heads see a device by region: his sub region when he has one, else his region
            $customers = $assigned
                ? User::whereIn('id', $assigned)->where('group_id', 2)->get(['id', 'region_id', 'sub_region_id'])
                : collect();
            $subRegionIds = $customers->pluck('sub_region_id')->filter()->unique()->values()->all();
            $regionIds = $customers->pluck('region_id')->filter()->unique()->values()->all();
            $regionManagers = [];
            if ($subRegionIds || $regionIds) {
                $regionManagers = User::where('group_id', 7)
                    ->where(function ($query) use ($subRegionIds, $regionIds) {
                        if ($subRegionIds) {
                            $query->whereIn('sub_region_id', $subRegionIds);
                        }
                        if ($regionIds) {
                            $query->orWhere(function ($noSub) use ($regionIds) {
                                $noSub->whereIn('region_id', $regionIds)
                                    ->where(function ($empty) {
                                        $empty->whereNull('sub_region_id')->orWhere('sub_region_id', 0);
                                    });
                            });
                        }
                    })
                    ->pluck('id')->all();
            }

            $creator = $device->user_id ? [$device->user_id] : [];

            return array_values(array_unique(array_map('intval', array_merge($assigned, $managers, $regionManagers, $global, $creator))));
        });

        return array_map(function ($userId) {
            return md5('user_' . $userId);
        }, $userIds);
    }

    public function broadcastOn()
    {
        return $this->rooms;
    }

    public function broadcastAs()
    {
        return 'position';
    }

    public function broadcastWith()
    {
        return $this->payload;
    }
}
