<?php

namespace App\Transformers\ApiV1;

use App\Transformers\BaseTransformer;
use Formatter;
use Tobuli\Entities\Device;

class VehicleDetailsTransformer extends BaseTransformer {

    protected static function requireLoads()
    {
        return ['traccar', 'driver', 'icon', 'sensors', 'services', 'deviceType'];
    }

    public function transform(Device $device)
    {
        $lat = $device->lat;
        $lng = $device->lng;

        $positionTime = $device->traccar && !empty($device->traccar->time)
            ? $device->traccar->time
            : null;

        $driver = $device->driver;

        return [
            'id'                  => (int)$device->id,
            'device_name'         => $device->name,
            'plate_number'        => $device->plate_number,
            'device_type'         => $device->deviceType ? $device->deviceType->title : null,

            // status & engine
            'status'              => $device->getStatus(),
            'engine_status'       => $device->getEngineStatus(),
            'engine_blocked'      => CustomerVehicleTransformer::engineBlocked($device),
            'engine_hours'        => $device->engine_hours,
            // MotoTrack: last online / offline duration
            'connection'          => (new \Tobuli\Services\DeviceConnectionService())->summary($device),
            'detect_engine'       => $device->detect_engine,

            // live movement
            'live_speed'          => $device->getSpeed(),
            'speed'               => Formatter::speed()->format($device->getSpeed()),
            'speed_unit'          => Formatter::speed()->unit(),
            'course'              => $device->course,
            'altitude'            => $device->altitude,

            // current position for the map
            'lat'                 => $lat,
            'lng'                 => $lng,
            'address'             => (!is_null($lat) && !is_null($lng)) ? getGeoAddress($lat, $lng) : null,
            'last_position_time'  => $positionTime,
            // Traccar time is UTC: see CustomerVehicleTransformer::utcStamp()
            'last_position_stamp' => CustomerVehicleTransformer::utcStamp($positionTime),
            'engine_changed_stamp' => CustomerVehicleTransformer::engineChangedStamp($device),
            'tail'                => $device->tail,

            // MotoTrack: battery readings the tracker sends (Traccar attributes in the latest position), null when it
            // does not send them. power = vehicle battery volts, battery = tracker's own battery volts, level = percent
            'power_voltage'       => $this->parameterNumber($device, 'power'),
            'battery_voltage'     => $this->parameterNumber($device, 'battery'),
            'battery_level'       => $this->parameterNumber($device, 'batteryLevel'),
            // MotoTrack: the tracker's SIM signal strength (Traccar attribute 'rssi': GT06 sends 0-4). Only the strength;
            // the SIM serial (iccid) and the cell tower are never sent to the app.
            'signal_rssi'         => $this->parameterNumber($device, 'rssi'),

            // travel
            // MotoTrack: both by the shared calculation (Tobuli\Services\DeviceDistance, same km as Playback and the reports).
            // total_distance = GPS odometer: km since the tracker was installed (not the vehicle's own dashboard odometer).
            'today_travel'        => Formatter::distance()->format(app(\Tobuli\Services\DeviceDistanceTotals::class)->todayKm($device)),
            'today_travel_unit'   => Formatter::distance()->unit(),
            'total_distance'      => Formatter::distance()->format(app(\Tobuli\Services\DeviceDistanceTotals::class)->odometerKm($device)),

            // driver
            'driver_name'         => $driver ? $driver->name : null,
            'driver'              => $driver ? [
                'id'          => (int)$driver->id,
                'name'        => $driver->name,
                'rfid'        => $driver->rfid,
                'phone'       => $driver->phone,
                'email'       => $driver->email,
                'description' => $driver->description,
            ] : null,

            // device data
            'imei'                => $device->imei,
            'vin'                 => $device->vin,
            'registration_number' => $device->registration_number,
            'device_model'        => $device->device_model,
            'sim_number'          => $device->sim_number,
            'object_owner'        => $device->object_owner,
            'comment'             => $device->comment,
            'additional_notes'    => $device->additional_notes,
            // MotoTrack: same value as the web Devices list and the payment report, "2026-11-20 16:03:55"
            // (Bangladesh time, as stored); null = no expiry. Not the account's display format, the app reads it.
            // null for corporate vehicles and sub-accounts: billing is handled by the main account only
            'expiration_date'     => ($device->isCorporate() || ($this->user && $this->user->isSubAccount())) ? null : ($device->expiration_date ?: null),
            'group_id'            => intval($device->pivot->group_id ?? 0),

            // map icon
            // icon_type, icon_url, icon_width, icon_height, icon_color
            ] + CustomerVehicleTransformer::iconData($device) + [

            // sensors & services
            'sensors'             => $device->getFormatSensors(),
            'services'            => $device->getFormatServices(),
        ];
    }

    /**
     * A numeric tracker attribute (e.g. 'power') rounded to 2 decimals, or null when it is missing or not a number.
     */
    protected function parameterNumber(Device $device, $key)
    {
        try {
            $value = $device->getParameter($key);
        } catch (\Throwable $e) {
            return null;
        }

        return is_numeric($value) ? round((float) $value, 2) : null;
    }
}
