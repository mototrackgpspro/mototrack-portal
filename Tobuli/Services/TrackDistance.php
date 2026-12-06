<?php namespace Tobuli\Services;

/**
 * MotoTrack: THE distance rules, used by every report, the app, the odometer and (in JavaScript, same numbers)
 * the Playback page, so all of them show the same km for the same vehicle and period.
 *
 *  - Points are taken in TIME order. The stored positions.distance is NOT used: when a tracker uploads saved
 *    points late (no network), they arrive mixed with live points and that column is measured from the wrong
 *    previous point, so adding it up counted the same road again (397 km instead of 127 km on 5 Dec 2026).
 *  - A step of at most 5 min where either end is faster than 3 km/h is driving: its straight-line km count.
 *  - A step longer than 5 min is a GPS gap: its straight-line km count when the vehicle moved 0.2 km or more
 *    (the vehicle drove while the tracker sent nothing). Shown as "in GPS gaps".
 *  - A step that would need more than 150 km/h is a GPS jump and is ignored.
 *  - A step belongs to the hour (and day) of the point it ends at. The first point of a period is measured from
 *    the last point before the period, so a drive while the tracker was offline counts on the day it came back.
 */
class TrackDistance
{
    const MOVE_SPEED  = 3;     // km/h
    const GAP_SECONDS = 300;
    const GAP_MOVE_KM = 0.2;
    const MAX_KMH     = 150;

    /**
     * A position row (object or array with time, latitude, longitude, speed) as a point, or null when it has
     * no coordinates (0,0 or empty), like the Playback page.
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

        return [
            'time'  => $time,
            'ts'    => $ts,
            'lat'   => (float) $lat,
            'lng'   => (float) $lng,
            'speed' => (float) ($row['speed'] ?? 0),
        ];
    }

    /** [driving km, gap km] of the step from point $a to point $b */
    public static function step(array $a, array $b): array
    {
        $dt = $b['ts'] - $a['ts'];
        $km = self::haversine($a['lat'], $a['lng'], $b['lat'], $b['lng']);

        if ($dt > 0 && $km / ($dt / 3600) > self::MAX_KMH) {
            return [0.0, 0.0];   // GPS jump
        }

        if ($dt > self::GAP_SECONDS) {
            return [0.0, $km >= self::GAP_MOVE_KM ? $km : 0.0];
        }

        if (round($a['speed']) > self::MOVE_SPEED || round($b['speed']) > self::MOVE_SPEED) {
            return [$km, 0.0];
        }

        return [0.0, 0.0];   // stopped
    }

    /**
     * Km per hour of the points (already in time order). $previous = the last point before them (or null).
     * Returns ['Y-m-d H:00:00' => ['drive' => km, 'gap' => km, 'points' => n], ...] in stored (Bangladesh) time.
     */
    public static function hourly(iterable $rows, $previous = null): array
    {
        $hours = [];
        $prev = $previous ? self::point($previous) : null;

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

            if ($prev) {
                list($drive, $gap) = self::step($prev, $p);
                $hours[$hour]['drive'] += $drive;
                $hours[$hour]['gap']   += $gap;
            }

            $prev = $p;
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
