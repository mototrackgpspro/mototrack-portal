<?php

namespace App\Transformers\ApiV1;

use App\Transformers\BaseTransformer;
use Tobuli\Entities\Device;
use Tobuli\Sensors\Types\Blocked;

class CustomerVehicleTransformer extends BaseTransformer {

    /**
     * Engine blocked (immobilizer / cut-off) from the device's "Blocked" sensor.
     * false when the Blocked plugin is off or the device has no Blocked sensor.
     */
    public static function engineBlocked(Device $device): bool
    {
        try {
            if (!Blocked::isEnabled())
                return false;

            $sensor = $device->getSensorByType(Blocked::getType());

            return $sensor ? (bool) $sensor->getValueCurrent($device)->getValue() : false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Address from the geocoder cache only (a geocoder call per vehicle made the vehicle list very slow).
     * null when it is not cached. Never throws, so a list can never fail because of an address.
     */
    protected static function cachedAddress($lat, $lng)
    {
        if (is_null($lat) || is_null($lng))
            return null;

        try {
            $geo = app('Tobuli\Helpers\GeoLocation\GeoLocation');

            return method_exists($geo, 'cachedAddress') ? $geo->cachedAddress($lat, $lng) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected static function requireLoads()
    {
        return ['traccar', 'driver', 'deviceType', 'sensors', 'icon'];
    }

    /**
     * Same relations as before, but only the ones the vehicles do not have yet (loadMissing), so a list that already
     * loaded them is not loaded a second time. The data is identical.
     */
    public static function loadRelations(&$data)
    {
        if ($data instanceof \Illuminate\Database\Eloquent\Collection) {
            $loads = static::requireLoads();

            if ($loads) {
                $data->loadMissing($loads);
            }

            // one query for the online / offline times of every vehicle of the list
            \Tobuli\Services\DeviceConnectionService::preload($data->pluck('id')->all());

            return;
        }

        parent::loadRelations($data);
    }

    /**
     * Device map icon as shown on the web map (status-specific image when the icon has one).
     */
    public static function iconData(Device $device): array
    {
        $icon = $device->icon;

        return [
            'icon_type'   => $icon ? $icon->type : null,
            'icon_url'    => $icon && $icon->path ? asset($icon->path) : null,
            'icon_width'  => $icon ? $icon->width : null,
            'icon_height' => $icon ? $icon->height : null,
            'icon_color'  => $device->getStatusColor(),
        ];
    }

    /**
     * Unix seconds of a date-time that Traccar wrote (traccar_devices.time, moved_at, engine_changed_at, positions.time).
     * All times are stored in Bangladesh time, like the server clock. null for an empty or broken value (0000-00-00 ...).
     * (The name is kept so existing callers do not change.)
     */
    public static function utcStamp($value)
    {
        if (empty($value) || substr((string) $value, 0, 4) === '0000') {
            return null;
        }

        // MotoTrack: all times are now stored in Bangladesh time (Traccar decoder.timezone removed),
        // the same clock PHP runs on, so a plain strtotime() gives the true unix time.
        $stamp = strtotime((string) $value);

        return $stamp ?: null;
    }

    /**
     * Unix seconds of the last time the engine switched on or off (the "since" time of Engine Off / Idling),
     * null when the tracker never reported a change. Stored in Bangladesh time, like the position time.
     */
    public static function engineChangedStamp(Device $device)
    {
        return self::utcStamp($device->traccar ? $device->traccar->engine_changed_at : null);
    }

    /**
     * MotoTrack: where an expired vehicle was when its subscription ran out. Device::lat / lng are null once it has
     * expired, so the app had no position and drew the vehicle from the live socket, still moving. The app now
     * freezes it here. Cached until the next renewal (the expiry date is in the key).
     *
     * @return array [lat, lng], or [null, null] when there is no position before the expiry
     */
    public static function positionAtExpiry(Device $device): array
    {
        // v2: the values cached before were 6 hours early
        $key = "vehicle_position_at_expiry:v2:{$device->id}:{$device->expiration_date}";

        return \Cache::rememberForever($key, function () use ($device) {
            try {
                $position = $device->traccar
                    ? $device->positions()
                        ->where('time', '<=', $device->expiresAt()->format('Y-m-d H:i:s')) // 12 PM BD, positions are stored in BD time
                        ->where('latitude', '!=', 0)
                        ->orderBy('time', 'desc')
                        ->first(['latitude', 'longitude'])
                    : null;
            } catch (\Throwable $e) {
                return [null, null]; // no positions table yet
            }

            return $position ? [cord($position->latitude), cord($position->longitude)] : [null, null];
        });
    }

    /** When the vehicle's current movement began; null when it is stopped or the tracker never reported movement. */
    public static function movingSinceStamp(Device $device)
    {
        $traccar = $device->traccar;

        if (!$traccar || empty($traccar->move_begin_at) || substr((string) $traccar->move_begin_at, 0, 4) === '0000') {
            return null;
        }

        if (!empty($traccar->stop_begin_at) && $traccar->stop_begin_at > $traccar->move_begin_at) {
            return null; // it stopped after it started moving
        }

        return self::utcStamp($traccar->move_begin_at);
    }

    public function transform(Device $device)
    {
        $lat = $device->lat;
        $lng = $device->lng;

        $isExpired = $device->isExpired();

        if ($lat === null && $isExpired) {
            [$lat, $lng] = self::positionAtExpiry($device);
        }

        $positionTime = $device->traccar && !empty($device->traccar->time)
            ? $device->traccar->time
            : null;

        $engineStatus = $device->getEngineStatus();
        if (is_null($engineStatus) && $device->traccar) {
            $engineOn  = isset($device->traccar->engine_on_at) ? strtotime($device->traccar->engine_on_at) : 0;
            $engineOff = isset($device->traccar->engine_off_at) ? strtotime($device->traccar->engine_off_at) : 0;
            $engineStatus = $engineOn && $engineOn > $engineOff;
        }

        return self::iconData($device) + [
            'id'                  => (int)$device->id,
            'device_name'         => $device->name,
            'plate_number'        => $device->plate_number,
            'device_type'         => $device->deviceType ? $device->deviceType->title : null,
            // the app offers only the renewal plans made for this type (DevicePlan::scopeForDevice)
            'device_type_id'      => $device->device_type_id ? (int) $device->device_type_id : null,
            'status'              => $device->getStatus(),
            // MotoTrack: the app shows the red EXPIRED badge ("Suspended" also means disabled)
            'is_expired'          => $isExpired,
            // MotoTrack: false = inactivated by admin (status is "Suspended" too); the portal counts these as
            // Inactivated, not Expired, so the app leaves them out of its Expired tile
            'active'              => (bool) $device->active,
            // tracker on backup battery (external power cut): the app shows the vehicle in the power cut color
            'power_cut'           => $device->isPowerCut(),
            'engine_status'       => $engineStatus,
            'engine_blocked'      => self::engineBlocked($device),
            'live_speed'          => $isExpired ? 0 : $device->getSpeed(), // expired: parked where it expired
            'driver_name'         => $device->driver ? $device->driver->name : null,
            'lat'                 => $lat,
            'lng'                 => $lng,
            // cache only: a geocoder call per vehicle made the list very slow. The app asks /geo_address
            // for the ones that are not cached yet.
            'address'             => self::cachedAddress($lat, $lng),
            'last_position_time'  => $positionTime,
            // see utcStamp()
            'last_position_stamp' => self::utcStamp($positionTime),
            // unix seconds the tracker last contacted the server (the portal's "Time"): moves on every heartbeat, even parked
            'last_connection_stamp' => self::utcStamp($device->traccar ? $device->traccar->server_time : null),
            // unix seconds of the last engine on / off change: how long it has been Engine Off or Idling
            'engine_changed_stamp' => self::engineChangedStamp($device),
            // unix seconds of the last time the vehicle's location changed (it moved); null when it never moved
            'last_moved_stamp'    => self::utcStamp($device->traccar ? $device->traccar->moved_at : null),
            // unix seconds the current movement began (null when it is not moving): how long it has been Moving
            'moving_since_stamp'  => self::movingSinceStamp($device),
            // MotoTrack: how long it has been online / offline (the same answer as GET /vehicle-details `connection`)
            'connection'          => (new \Tobuli\Services\DeviceConnectionService())->summary($device),
        ];
    }
}
