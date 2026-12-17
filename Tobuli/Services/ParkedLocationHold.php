<?php

namespace Tobuli\Services;

/**
 * MotoTrack: keeps a parked vehicle at its last good GPS point. Under a building the GPS loses the sky and reports
 * spots 50-100 m away. Only the location that is SHOWN changes: history, distance and alerts use the real points.
 */
class ParkedLocationHold
{
    const MAX_DRIFT_M = 300;      // farther than this from the held spot may be a real move (tow, theft)
    const FAR_FIXES_TO_RELEASE = 3;
    const MIN_JUMP_M = 40;
    const STALE_M = 1000;         // engine already off this far from the last driving point: we missed the drive

    /**
     * @param array $state What was remembered after the previous report ([] at first)
     * @param array $fix   ['lat', 'lng', 'speed' (km/h), 'time' (unix seconds)]
     * @param bool|null $engineOn null: this report does not say
     * @return array [new state, ['lat' => .., 'lng' => ..] to show instead, or null to show the report as it is]
     */
    public static function step(array $state, array $fix, $engineOn, $minMovingSpeed)
    {
        if ($engineOn === null) {
            $engineOn = $state['engine'] ?? true;
        }
        $state['engine'] = (bool) $engineOn;

        if ($engineOn) {
            unset($state['hold'], $state['far'], $state['released']);
            if ($fix['speed'] >= $minMovingSpeed) {
                $state['prev'] = $state['last'] ?? null;
                $state['last'] = $fix;
            }

            return [$state, null];
        }

        if (! empty($state['released']) || empty($state['last'])) {
            return [$state, null];
        }

        if (empty($state['hold'])) {
            $good = self::lastGood($state['prev'] ?? null, $state['last']);
            if (self::meters($good, $fix) > self::STALE_M) {
                $state['released'] = true;

                return [$state, null];
            }
            $state['hold'] = ['lat' => $good['lat'], 'lng' => $good['lng']];
            $state['far'] = [];
        }

        if (self::meters($state['hold'], $fix) <= self::MAX_DRIFT_M) {
            $state['far'] = [];
        } elseif (count($state['far'] += [$fix['time'] => true]) >= self::FAR_FIXES_TO_RELEASE) {
            // counted by GPS time: a heartbeat repeating one wild point is not a moving vehicle
            unset($state['hold']);
            $state['released'] = true;

            return [$state, null];
        }

        return [$state, $state['hold']];
    }

    /** The last driving point, unless reaching it needed an impossible speed: then the point before it. */
    protected static function lastGood($prev, array $last)
    {
        if (! $prev) {
            return $last;
        }
        $meters = self::meters($prev, $last);
        $kmh = $meters / max(1, $last['time'] - $prev['time']) * 3.6;
        $isJump = $meters > self::MIN_JUMP_M && $kmh > 2 * max($prev['speed'], $last['speed']) + 10;

        return $isJump ? $prev : $last;
    }

    protected static function meters(array $a, array $b)
    {
        $x = deg2rad($b['lng'] - $a['lng']) * cos(deg2rad(($a['lat'] + $b['lat']) / 2));
        $y = deg2rad($b['lat'] - $a['lat']);

        return sqrt($x * $x + $y * $y) * 6371000;
    }
}
