<?php

namespace Cmsv6;

use Carbon\Carbon;

/**
 * Converts one CMSV6 getDeviceStatus row into the array format
 * MotoTrack's positions pipeline (App\Console\PositionsStack -> insert:run) expects.
 * Same format as the built-in Frontend\GpsDataController@insert.
 */
class PositionMapper
{
    protected $config;

    public function __construct(array $syncConfig)
    {
        $this->config = $syncConfig;
    }

    /** @return array|null  null when the row has no usable fix */
    public function map(array $s, string $imei): ?array
    {
        [$lat, $lng] = $this->coordinates($s);

        if ($lat === null || empty($s['gt'])) {
            return null;
        }

        try {
            $time = Carbon::parse($s['gt'], $this->config['timezone']);
        } catch (\Throwable $e) {
            return null;
        }

        $speedKmh = isset($s['sp']) ? ((float) $s['sp']) / 10 : 0.0; // CMSV6 speed is km/h * 10

        $attributes = [
            'cmsv6_online' => (int) ($s['ol'] ?? 0),
        ];

        if (isset($s['s1'])) {
            $attributes['cmsv6_s1'] = (int) $s['s1'];

            if ($this->config['acc_bit'] !== null && $this->config['acc_bit'] !== '') {
                $attributes['ignition'] = (((int) $s['s1']) >> (int) $this->config['acc_bit']) & 1 ? true : false;
            }
        }

        if (isset($s['lc'])) {
            $attributes['cmsv6_mileage'] = $s['lc'];
        }

        return [
            'fixTime'    => $time->getTimestamp() * 1000,
            'valid'      => 1,
            'imei'       => $imei,
            'latitude'   => $lat,
            'longitude'  => $lng,
            'attributes' => $attributes,
            'speed'      => $speedKmh / 1.852, // pipeline expects knots
            'altitude'   => (float) ($s['hgt'] ?? 0),
            'course'     => (float) ($s['hx'] ?? 0),
            'protocol'   => $this->config['protocol'],
        ];
    }

    protected function coordinates(array $s): array
    {
        // Raw WGS84 integers (degrees * 1,000,000)
        if (!empty($s['lat']) && !empty($s['lng'])) {
            $lat = ((float) $s['lat']) / 1000000;
            $lng = ((float) $s['lng']) / 1000000;
            if ($this->valid($lat, $lng)) {
                return [$lat, $lng];
            }
        }

        // Map-corrected strings
        if (!empty($s['mlat']) && !empty($s['mlng'])) {
            $lat = (float) $s['mlat'];
            $lng = (float) $s['mlng'];
            if ($this->valid($lat, $lng)) {
                return [$lat, $lng];
            }
        }

        return [null, null];
    }

    protected function valid(float $lat, float $lng): bool
    {
        return abs($lat) <= 90 && abs($lng) <= 180 && !($lat == 0.0 && $lng == 0.0);
    }
}
