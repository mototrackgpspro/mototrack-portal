<?php namespace Tobuli\Services;

/**
 * MotoTrack: THE distance rules, used by every report, the app, the odometer and the Playback page total, so all of
 * them show the same km for the same vehicle and period.
 *
 *  - Points are taken in TIME order. The stored positions.distance is NOT used: when a tracker uploads saved
 *    points late (no network), they arrive mixed with live points and that column is measured from the wrong
 *    previous point, so adding it up counted the same road again (397 km instead of 127 km on 5 Dec 2026).
 *  - Only points WITH a GPS fix (positions.valid > 0) are measured. A "no GPS" point is a guess (the last fix or a
 *    mobile-tower location, often kilometres off): measuring to it and back added km that were never driven.
 *    (Same as the "Real distance" of the Device Postmortem page.) A row without a `valid` value counts as a fix.
 *  - A step of at most 5 min where either end is faster than 3 km/h is driving: its straight-line km count.
 *  - A step longer than 5 min is a GPS gap: its straight-line km count when the vehicle moved 0.2 km or more
 *    (the vehicle drove while the tracker sent nothing). Shown as "in GPS gaps". The tracker's own odometer is used
 *    instead of the straight line when both points have it and it is believable (1-3x the line, max 150 km/h).
 *  - A step that would need more than 150 km/h (or a different place at the same second) is a GPS jump: it is
 *    ignored AND the next step is measured from the last good point, not from the jump (before, the way back from a
 *    wrong point was counted as driving). After 3 points in a row that agree with each other but not with the last
 *    good point, that last good point was the wrong one: measuring starts again from the new place.
 *  - A step belongs to the hour (and day) of the point it ends at. The first point of a period is measured from
 *    the last point before the period, so a drive while the tracker was offline counts on the day it came back.
 */
class TrackDistance
{
    const MOVE_SPEED  = 3;     // km/h
    const GAP_SECONDS = 300;
    const GAP_MOVE_KM = 0.2;
    const MAX_KMH     = 150;
    const GAP_ODO_MAX_FACTOR = 3;   // an odometer difference over 3x the straight line is not believed

    /** two points at the same second further apart than this are a jump (closer = the same place, GPS noise) */
    const SAME_TIME_KM = 0.05;

    /** points in a row that agree with each other but not with the last good point: start again from them */
    const REANCHOR_POINTS = 3;

    /**
     * A position row (object or array with time, latitude, longitude, speed and optionally valid) as a point, or
     * null when it has no coordinates (0,0 or empty). 'valid' = it has a GPS fix (true when the row has no value).
     */
    public static function point($row): ?array
    {
        $row = (array) $row;

        $lat = $row['latitude'] ?? null;
        $lng = $row['longitude'] ?? null;

        if ($lat === null || $lng === null || $lat === '' || $lng === '' || ((float) $lat == 0 && (float) $lng == 0)) {
            return null;
        }

        $time = (string) ($row['time'] ?? '');
        $ts = strtotime($time);

        if (!$ts) {
            return null;
        }

        $valid = !array_key_exists('valid', $row) || $row['valid'] === null || $row['valid'] === '' || (int) $row['valid'] > 0;

        return [
            'time'  => $time,
            'ts'    => $ts,
            'lat'   => (float) $lat,
            'lng'   => (float) $lng,
            'speed' => (float) ($row['speed'] ?? 0),
            'valid' => $valid,
            // tracker's hardware odometer (metres in positions.other) as km, or null
            'odo'   => preg_match('/<odometer>\s*([0-9.]+)\s*</i', (string) ($row['other'] ?? ''), $m) ? $m[1] / 1000 : null,
        ];
    }

    /** A point with coordinates AND a GPS fix (the only points that are measured), or null. */
    public static function usable($row): ?array
    {
        $p = self::point($row);

        return ($p && $p['valid']) ? $p : null;
    }

    /** true when going from $a to $b is impossible: a GPS jump, not real movement */
    public static function isJump(array $a, array $b): bool
    {
        $dt = $b['ts'] - $a['ts'];
        $km = self::haversine($a['lat'], $a['lng'], $b['lat'], $b['lng']);

        if ($dt <= 0) {
            return $km > self::SAME_TIME_KM;
        }

        return $km / ($dt / 3600) > self::MAX_KMH;
    }

    /** [driving km, gap km] of the step from point $a to point $b ([0, 0] for a GPS jump) */
    public static function step(array $a, array $b): array
    {
        if (self::isJump($a, $b)) {
            return [0.0, 0.0];
        }

        $dt = $b['ts'] - $a['ts'];
        $km = self::haversine($a['lat'], $a['lng'], $b['lat'], $b['lng']);

        if ($dt > self::GAP_SECONDS) {
            if ($km < self::GAP_MOVE_KM) {
                return [0.0, 0.0];
            }

            // the road is longer than the straight line: use the tracker's odometer when it is believable
            if (isset($a['odo'], $b['odo'])) {
                $odo = $b['odo'] - $a['odo'];

                if ($odo >= $km && $odo <= $km * self::GAP_ODO_MAX_FACTOR && $odo / ($dt / 3600) <= self::MAX_KMH) {
                    $km = $odo;
                }
            }

            return [0.0, $km];
        }

        if (round($a['speed']) > self::MOVE_SPEED || round($b['speed']) > self::MOVE_SPEED) {
            return [$km, 0.0];
        }

        return [0.0, 0.0];   // stopped
    }

    /**
     * Km per hour of the points (already in time order). $previous = the last point before them (or null).
     * Returns ['Y-m-d H:00:00' => ['drive' => km, 'gap' => km, 'points' => n], ...] in stored (Bangladesh) time.
     * 'points' counts every point with coordinates (also the ones without a GPS fix), so hours that only have
     * "no GPS" points are still listed (with 0 km).
     */
    public static function hourly(iterable $rows, $previous = null): array
    {
        $hours = [];
        $prev = $previous ? self::usable($previous) : null;   // the last good point: the next step starts here
        $pending = null;                                       // the last point refused as a jump
        $pendingRun = 0;                                       // refused points in a row that agree with each other

        foreach ($rows as $row) {
            $p = self::point($row);

            if (!$p) {
                continue;
            }

            $hour = substr($p['time'], 0, 13) . ':00:00';

            if (!isset($hours[$hour])) {
                $hours[$hour] = ['drive' => 0.0, 'gap' => 0.0, 'points' => 0];
            }

            $hours[$hour]['points']++;

            if (!$p['valid']) {
                continue;   // no GPS fix: not measured
            }

            if (!$prev) {
                $prev = $p;
                continue;
            }

            if (self::isJump($prev, $p)) {
                $pendingRun = ($pending && !self::isJump($pending, $p)) ? $pendingRun + 1 : 1;
                $pending = $p;

                if ($pendingRun >= self::REANCHOR_POINTS) {
                    // the points agree with each other: the last good point was the wrong one
                    $prev = $p;
                    $pending = null;
                    $pendingRun = 0;
                }

                continue;
            }

            list($drive, $gap) = self::step($prev, $p);
            $hours[$hour]['drive'] += $drive;
            $hours[$hour]['gap']   += $gap;

            $prev = $p;
            $pending = null;
            $pendingRun = 0;
        }

        return $hours;
    }

    /** Straight-line km between two coordinates (same formula as the Playback page). */
    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = M_PI / 180;
        $dLat = ($lat2 - $lat1) * $r;
        $dLng = ($lng2 - $lng1) * $r;
        $x = sin($dLat / 2) ** 2 + cos($lat1 * $r) * cos($lat2 * $r) * sin($dLng / 2) ** 2;

        return 2 * 6371 * atan2(sqrt($x), sqrt(1 - $x));
    }
}
