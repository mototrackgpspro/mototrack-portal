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

    protected static function requireLoads()
    {
        return ['traccar', 'driver', 'deviceType', 'sensors'];
    }

    public function transform(Device $device)
    {
        $lat = $device->lat;
        $lng = $device->lng;

        $positionTime = $device->traccar && !empty($device->traccar->time)
            ? $device->traccar->time
            : null;

        $engineStatus = $device->getEngineStatus();
        if (is_null($engineStatus) && $device->traccar) {
            $engineOn  = isset($device->traccar->engine_on_at) ? strtotime($device->traccar->engine_on_at) : 0;
            $engineOff = isset($device->traccar->engine_off_at) ? strtotime($device->traccar->engine_off_at) : 0;
            $engineStatus = $engineOn && $engineOn > $engineOff;
        }

        return [
            'id'                  => (int)$device->id,
            'device_name'         => $device->name,
            'plate_number'        => $device->plate_number,
            'device_type'         => $device->deviceType ? $device->deviceType->title : null,
            'status'              => $device->getStatus(),
            'engine_status'       => $engineStatus,
            'engine_blocked'      => self::engineBlocked($device),
            'live_speed'          => $device->getSpeed(),
            'driver_name'         => $device->driver ? $device->driver->name : null,
            'lat'                 => $lat,
            'lng'                 => $lng,
            'address'             => (!is_null($lat) && !is_null($lng)) ? getGeoAddress($lat, $lng) : null,
            'last_position_time'  => $positionTime,
            'last_position_stamp' => $positionTime ? strtotime($positionTime) : null,
        ];
    }
}
