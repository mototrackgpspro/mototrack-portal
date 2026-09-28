<?php

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Tobuli\Entities\Device;

/**
 * Live position push for the mobile app / live map.
 *
 * Published through the Redis broadcaster to every user of the device, room md5('user_<id>')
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

        $this->rooms = $device->users()->pluck('users.id')
            ->map(function ($userId) {
                return md5('user_' . $userId);
            })
            ->all();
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
