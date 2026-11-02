<?php

namespace App\ErpApi\Support;

/**
 * Builds stop / parking periods from a time-ordered stream of positions.
 * A stop is a run of points slower than $minSpeed. It ends at the first point that moves again.
 */
class ParkingBuilder
{
    /**
     * @param iterable $rows  objects/arrays with time (unix seconds), lat, lng, speed, ignition (bool|null)
     * @return array[] ['start' => ts, 'end' => ts, 'lat', 'lng', 'ignition_on' => bool, 'ongoing' => bool]
     */
    public static function build(iterable $rows, float $minSpeed, int $minDurationSec): array
    {
        $stops = [];
        $cur   = null;

        $close = function (array $c, int $end, bool $ongoing) use (&$stops, $minDurationSec) {
            if ($end - $c['start'] >= $minDurationSec) {
                $stops[] = [
                    'start'       => $c['start'],
                    'end'         => $end,
                    'lat'         => $c['lat'],
                    'lng'         => $c['lng'],
                    'ignition_on' => $c['ign'],
                    'ongoing'     => $ongoing,
                ];
            }
        };

        foreach ($rows as $r) {
            $r = (array)$r;

            if ($r['speed'] < $minSpeed) {
                if ($cur === null) {
                    $cur = ['start' => $r['time'], 'lat' => $r['lat'], 'lng' => $r['lng'], 'ign' => false, 'last' => $r['time']];
                }
                $cur['last'] = $r['time'];
                if (!empty($r['ignition'])) {
                    $cur['ign'] = true;
                }
            } else {
                if ($cur !== null) {
                    $close($cur, $r['time'], false);
                    $cur = null;
                }
            }
        }

        if ($cur !== null) {
            $close($cur, $cur['last'], true);
        }

        return $stops;
    }
}
