<?php

namespace App\Transformers\ApiV1;

use App\Transformers\BaseTransformer;
use Tobuli\Entities\Device;

class CustomerVehicleTransformer extends BaseTransformer {

    protected static function requireLoads()
    {
        return ['traccar', 'driver'];
    }

    public function transform(Device $device)
    {
        $lat = $device->lat;
        $lng = $device->lng;

        $positionTime = $device->traccar && !empty($device->traccar->time)
            ? $device->traccar->time
            : null;

        return [
            'id'                  => (int)$device->id,
            'device_name'         => $device->name,
            'plate_number'        => $device->plate_number,
            'status'              => $device->getStatus(),
            'engine_status'       => $device->getEngineStatus(),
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
