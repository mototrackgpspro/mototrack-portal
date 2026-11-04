<?php

namespace Tobuli\Services;

use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Geofence;
use Tobuli\Entities\User;

/**
 * Geofences that belong to a device, ready to draw on the mobile map.
 *
 * A geofence belongs to a device when:
 *   - one of the user's alerts watches the device (alert_device) and uses the geofence (alert_geofence), or
 *   - the geofence was saved with that device_id (geofences.device_id).
 * Only geofences owned by the user are returned.
 */
class DeviceGeofenceMapService
{
    /** @var User */
    protected $user;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    /**
     * @param int[] $deviceIds
     * @return array [device_id => [geofence, ...]]
     */
    public function forDevices(array $deviceIds): array
    {
        $deviceIds = array_values(array_unique(array_map('intval', $deviceIds)));

        $result = array_fill_keys($deviceIds, []);

        if (empty($deviceIds)) {
            return $result;
        }

        $links = [];

        // via alerts
        DB::table('alert_device')
            ->join('alerts', 'alerts.id', '=', 'alert_device.alert_id')
            ->join('alert_geofence', 'alert_geofence.alert_id', '=', 'alerts.id')
            ->where('alerts.user_id', $this->user->id)
            ->whereIn('alert_device.device_id', $deviceIds)
            ->select('alert_device.device_id', 'alert_geofence.geofence_id')
            ->distinct()
            ->get()
            ->each(function ($row) use (&$links) {
                $links[(int) $row->device_id][(int) $row->geofence_id] = true;
            });

        // via geofences.device_id
        Geofence::userOwned($this->user)
            ->whereIn('device_id', $deviceIds)
            ->get(['id', 'device_id'])
            ->each(function ($geofence) use (&$links) {
                $links[(int) $geofence->device_id][(int) $geofence->id] = true;
            });

        $geofenceIds = [];
        foreach ($links as $ids) {
            $geofenceIds = array_merge($geofenceIds, array_keys($ids));
        }

        if (empty($geofenceIds)) {
            return $result;
        }

        $geofences = Geofence::userOwned($this->user)
            ->whereIn('id', array_unique($geofenceIds))
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        // each geofence is formatted once, even when many vehicles use it
        $formatted = [];

        foreach ($links as $deviceId => $ids) {
            foreach (array_keys($ids) as $geofenceId) {
                if ($geofences->has($geofenceId)) {
                    if (!isset($formatted[$geofenceId])) {
                        $formatted[$geofenceId] = $this->format($geofences->get($geofenceId));
                    }

                    $result[$deviceId][] = $formatted[$geofenceId];
                }
            }
        }

        return $result;
    }

    public function forDevice(int $deviceId): array
    {
        return $this->forDevices([$deviceId])[$deviceId] ?? [];
    }

    protected function format(Geofence $geofence): array
    {
        $isCircle = $geofence->type === Geofence::TYPE_CIRCLE;

        $polygon = [];
        if (!$isCircle) {
            $coordinates = json_decode($geofence->coordinates, true);

            foreach ((array) $coordinates as $point) {
                if (isset($point['lat'], $point['lng'])) {
                    $polygon[] = ['lat' => (float) $point['lat'], 'lng' => (float) $point['lng']];
                }
            }
        }

        $center = $isCircle ? $geofence->center : null;

        return [
            'id'            => (int) $geofence->id,
            'name'          => $geofence->name,
            'type'          => $geofence->type ?: Geofence::TYPE_POLYGON,
            'active'        => (bool) $geofence->active,
            'polygon_color' => $geofence->polygon_color,
            'speed_limit'   => $geofence->speed_limit,
            'group_id'      => (int) $geofence->group_id,
            'polygon'       => $polygon,
            'center'        => $center ? ['lat' => (float) $center['lat'], 'lng' => (float) $center['lng']] : null,
            'radius'        => $isCircle ? (float) $geofence->radius : null,
        ];
    }
}
