<?php namespace Tobuli\Services;

/**
 * ============================================================================
 * LOCKED DISTANCE ENGINE — DO NOT MODIFY WITHOUT EXPLICIT OWNER PERMISSION
 * ============================================================================
 * IMPORTANT NOTE FOR AI AGENTS & DEVELOPERS:
 * This file is the calibrated, production-verified distance engine for
 * MotoTrack (verified against physical odometers and tracker hardware
 * <odometer> across the live fleet: DM TA 22-0647, DM GA 32-4468,
 * DM GHA 15-8688, DM TA 16-9262).
 *
 * DO NOT alter any thresholds, constants, gap rules, odometer checks, spike
 * filters, or step/hourly formulas in this file unless the user explicitly
 * asks to change distance calculation logic and approves the exact change.
 * ============================================================================
 *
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

    /** max speed (km/h) and step km treated as parked GPS drift when both ends report ignition=false */
    const IGNITION_OFF_MAX_SPEED = 12;
    const IGNITION_OFF_MAX_KM    = 0.1;

    /** out-and-back 1-point GPS spike: A->B->C where B jumps >=40m away and snaps back within 45s */
    const SPIKE_MIN_LEG_KM   = 0.04;
    const SPIKE_MAX_SPAN_SEC = 45;
    const SPIKE_MAX_NET_KM   = 0.03;
    const SPIKE_NET_RATIO    = 0.25;
    const SPIKE_MIN_EXTRA_KM = 0.06;

    /** points closer than this (25 m) to the last counted point (and < 5 min later) are GPS noise: skipped, not summed.
     *  The tracker sends a point every 1-2 s with metres of noise, so summing every step added ~30% in slow traffic. */
    const MIN_STEP_KM = 0.025;

    /** a driving step (up to this many seconds) cannot be longer than 1.15x the average of its two reported speeds x time:
     *  the 15% margin accounts for integer speed truncation and acceleration between packets, while still capping
     *  sideways GPS wander. */
    const SPEED_CAP_MAX_DT = 30;
    const SPEED_CAP_FACTOR = 1.15;

    /** low-speed micro-jitter threshold (5 m at <= 8 km/h) and hardware odometer step sanity bounds */
    const MICRO_JITTER_KM        = 0.005;
    const MICRO_JITTER_MAX_SPEED = 8;
    const STEP_ODO_MIN_FACTOR    = 0.80;
    const STEP_ODO_ZERO_MAX_KM   = 0.05;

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
        $other = (string) ($row['other'] ?? '');

        return [
            'id'       => $row['id'] ?? null,
            'time'     => $time,
            'ts'       => $ts,
            'lat'      => (float) $lat,
            'lng'      => (float) $lng,
            'speed'    => (float) ($row['speed'] ?? 0),
            'valid'    => $valid,
            // tracker's hardware odometer (metres in positions.other) as km, or null
            'odo'      => preg_match('/<odometer>\s*([0-9.]+)\s*</i', $other, $m) ? $m[1] / 1000 : null,
            // explicit ignition flag from positions.other (true/false), or null when not reported
            'ignition' => preg_match('/<ignition>\s*(true|false|1|0)\s*</i', $other, $im)
                ? in_array(strtolower($im[1]), ['true', '1'], true)
                : null,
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

    /**
     * true when $b is a single-point out-and-back GPS spike between $a and $c:
     *  - fast spike: jumps >=40 m off the road and snaps back within 45 s, adding >=60 m of fake detour
     *  - parked/stale gap teleport: jumps >=1 km away at <=3 km/h and returns to the same spot within 2 hours
     */
    public static function isOutAndBackSpike(array $a, array $b, array $c): bool
    {
        $dtTotal = $c['ts'] - $a['ts'];

        if ($dtTotal <= 0) {
            return false;
        }

        $ab = self::haversine($a['lat'], $a['lng'], $b['lat'], $b['lng']);
        $bc = self::haversine($b['lat'], $b['lng'], $c['lat'], $c['lng']);
        $ac = self::haversine($a['lat'], $a['lng'], $c['lat'], $c['lng']);
        $detour = $ab + $bc;

        if ($dtTotal <= self::SPIKE_MAX_SPAN_SEC) {
            if ($ab < self::SPIKE_MIN_LEG_KM || $bc < self::SPIKE_MIN_LEG_KM) {
                return false;
            }

            if ($detour - $ac < self::SPIKE_MIN_EXTRA_KM) {
                return false;
            }

            return $ac <= self::SPIKE_MAX_NET_KM || $ac < $detour * self::SPIKE_NET_RATIO;
        }

        // Parked/stale single-point teleport across a gap (up to 2 hours): jumps >=1 km at <=3 km/h and snaps back
        if ($dtTotal <= 7200 && $ab >= 1.0 && $bc >= 1.0 && round((float) ($b['speed'] ?? 0)) <= self::MOVE_SPEED) {
            return $ac <= 0.3 || $ac < $detour * 0.05;
        }

        return false;
    }

    /**
     * true when both ends explicitly report ignition=false and the movement is small/slow parked GPS drift
     * (real towing or unwired-ACC driving above 12 km/h or >= 100 m still counts).
     */
    public static function isIgnitionOffDrift(array $a, array $b, float $km): bool
    {
        return ($a['ignition'] ?? null) === false
            && ($b['ignition'] ?? null) === false
            && max($a['speed'], $b['speed']) <= self::IGNITION_OFF_MAX_SPEED
            && $km < self::IGNITION_OFF_MAX_KM;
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

            // Use the tracker's hardware odometer to validate and refine gap distance.
            // If both points carry a non-reset odometer and the odometer didn't move, went backwards,
            // or jumped faster than MAX_KMH, the gap is a stale/corrupt teleport — not real driving.
            if (isset($a['odo'], $b['odo']) && $a['odo'] > 1.0 && $b['odo'] > 1.0) {
                $odo = $b['odo'] - $a['odo'];

                if ($odo <= 0.0 || $odo / ($dt / 3600) > self::MAX_KMH) {
                    return [0.0, 0.0];
                }

                if ($odo >= $km && $odo <= $km * self::GAP_ODO_MAX_FACTOR) {
                    $km = $odo;
                }
            }

            return [0.0, $km];
        }

        if (self::isIgnitionOffDrift($a, $b, $km)) {
            return [0.0, 0.0];
        }

        if (round($a['speed']) > self::MOVE_SPEED || round($b['speed']) > self::MOVE_SPEED) {
            if ($km < self::MICRO_JITTER_KM && max($a['speed'], $b['speed']) <= self::MICRO_JITTER_MAX_SPEED) {
                return [0.0, 0.0];
            }

            // Use the tracker's Kalman-filtered hardware <odometer> delta when believable and <= Haversine,
            // eliminating lateral GPS zig-zag overcounting without ever exceeding the odometer.
            if (isset($a['odo'], $b['odo'])) {
                $odo = $b['odo'] - $a['odo'];

                if ($odo == 0.0 && $km < self::STEP_ODO_ZERO_MAX_KM) {
                    return [0.0, 0.0];
                }

                if ($odo > 0 && $odo <= $km && $odo >= $km * self::STEP_ODO_MIN_FACTOR) {
                    $km = $odo;   // not returned yet: the speed cap below applies to it too
                }
            }

            if ($dt <= self::SPEED_CAP_MAX_DT) {
                $km = min($km, ($a['speed'] + $b['speed']) / 2 * self::SPEED_CAP_FACTOR * $dt / 3600);
            }

            return [$km, 0.0];
        }

        return [0.0, 0.0];   // stopped
    }

    /**
     * Km per hour of the points (already in time order). $previous = the last point before them (or null).
     * Returns ['Y-m-d H:00:00' => ['drive' => km, 'gap' => km, 'points' => n, 'ignored_jumps' => n,
     * 'ignored_jumps_km' => km, 'ignored_parked_km' => km], ...] in stored (Bangladesh) time.
     * 'points' counts every point with coordinates (also the ones without a GPS fix), so hours that only have
     * "no GPS" points are still listed (with 0 km).
     * $onStep($point, $km) is called for every counted step with the point it ends at.
     */
    public static function hourly(iterable $rows, $previous = null, ?callable $onStep = null): array
    {
        $hours = [];
        $prev = $previous ? self::usable($previous) : null;   // the last committed good point
        $buffered = null;                                      // 1-point lookahead to detect out-and-back spikes
        $pending = null;                                       // the last point refused as a >150 km/h jump
        $pendingRun = 0;                                       // refused points in a row that agree with each other

        $ensureHour = function (string $time) use (&$hours): string {
            $hour = substr($time, 0, 13) . ':00:00';
            if (!isset($hours[$hour])) {
                $hours[$hour] = [
                    'drive'             => 0.0,
                    'gap'               => 0.0,
                    'points'            => 0,
                    'ignored_jumps'     => 0,
                    'ignored_jumps_km'  => 0.0,
                    'ignored_parked_km' => 0.0,
                ];
            }
            return $hour;
        };

        $commit = function (array $a, array $b) use (&$hours, $ensureHour, $onStep): void {
            $hour = $ensureHour($b['time']);
            list($drive, $gap) = self::step($a, $b);
            $hours[$hour]['drive'] += $drive;
            $hours[$hour]['gap']   += $gap;

            if ($onStep && $drive + $gap > 0) {
                $onStep($b, $drive + $gap);
            }

            if ($drive == 0.0 && $gap == 0.0) {
                $dt = $b['ts'] - $a['ts'];
                $km = self::haversine($a['lat'], $a['lng'], $b['lat'], $b['lng']);
                if ($dt <= self::GAP_SECONDS && $km > 0.0) {
                    $hours[$hour]['ignored_parked_km'] += $km;
                }
            }
        };

        foreach ($rows as $row) {
            $p = self::point($row);

            if (!$p) {
                continue;
            }

            $hour = $ensureHour($p['time']);
            $hours[$hour]['points']++;

            if (!$p['valid']) {
                continue;   // no GPS fix: not measured
            }

            if (!$prev) {
                $prev = $p;
                continue;
            }

            $anchor = $buffered ?: $prev;

            $fromAnchor = self::haversine($anchor['lat'], $anchor['lng'], $p['lat'], $p['lng']);

            if ($p['ts'] - $anchor['ts'] <= self::GAP_SECONDS && $fromAnchor < self::MIN_STEP_KM) {
                $hours[$hour]['ignored_parked_km'] += $fromAnchor;
                continue;
            }

            if (self::isJump($anchor, $p)) {
                // If $buffered was an isolated teleport away from $prev and $p is right back near $prev,
                // drop $buffered as the fake jump instead of rejecting real point $p.
                if ($buffered && !self::isJump($prev, $p)) {
                    $prevToBuf = self::haversine($prev['lat'], $prev['lng'], $buffered['lat'], $buffered['lng']);
                    $prevToP   = self::haversine($prev['lat'], $prev['lng'], $p['lat'], $p['lng']);

                    if ($prevToBuf >= self::GAP_MOVE_KM && ($prevToP <= self::GAP_MOVE_KM || $prevToP < $prevToBuf * 0.25)) {
                        $spikeHour = $ensureHour($buffered['time']);
                        $hours[$spikeHour]['ignored_jumps']++;
                        $hours[$spikeHour]['ignored_jumps_km'] += $prevToBuf;
                        $buffered = $p;
                        $pending = null;
                        $pendingRun = 0;
                        continue;
                    }
                }

                $hours[$hour]['ignored_jumps']++;
                $hours[$hour]['ignored_jumps_km'] += self::haversine($anchor['lat'], $anchor['lng'], $p['lat'], $p['lng']);

                $pendingRun = ($pending && !self::isJump($pending, $p)) ? $pendingRun + 1 : 1;
                $pending = $p;

                if ($pendingRun >= self::REANCHOR_POINTS) {
                    // the points agree with each other: the last good point was the wrong one
                    if ($buffered) {
                        $prevToBuf = self::haversine($prev['lat'], $prev['lng'], $buffered['lat'], $buffered['lng']);
                        $prevToP   = self::haversine($prev['lat'], $prev['lng'], $p['lat'], $p['lng']);
                        // Only commit $buffered if it wasn't itself the outlier that caused the re-anchor
                        if ($prevToBuf < self::GAP_MOVE_KM || $prevToP >= $prevToBuf * 0.5) {
                            $commit($prev, $buffered);
                        }
                        $buffered = null;
                    }
                    $prev = $p;
                    $pending = null;
                    $pendingRun = 0;
                }

                continue;
            }

            $pending = null;
            $pendingRun = 0;

            if (!$buffered) {
                $buffered = $p;
                continue;
            }

            if (self::isOutAndBackSpike($prev, $buffered, $p)) {
                $spikeHour = $ensureHour($buffered['time']);
                $ab = self::haversine($prev['lat'], $prev['lng'], $buffered['lat'], $buffered['lng']);
                $bc = self::haversine($buffered['lat'], $buffered['lng'], $p['lat'], $p['lng']);
                $ac = self::haversine($prev['lat'], $prev['lng'], $p['lat'], $p['lng']);
                $hours[$spikeHour]['ignored_jumps']++;
                $hours[$spikeHour]['ignored_jumps_km'] += max(0.0, $ab + $bc - $ac);
                // drop $buffered; keep $p as the new lookahead from $prev
                $buffered = $p;
                continue;
            }

            $commit($prev, $buffered);
            $prev = $buffered;
            $buffered = $p;
        }

        if ($prev && $buffered) {
            $commit($prev, $buffered);
        }

        return $hours;
    }

    /**
     * [position id => km of the step ending there], by the same rules (and so the same total) as hourly(). Points that
     * add nothing are left out. Used by the history reports (trips, travel sheet), which add km point by point.
     */
    public static function pointKm(iterable $rows, $previous = null): array
    {
        $km = [];

        self::hourly($rows, $previous, function (array $point, float $step) use (&$km) {
            $km[$point['id']] = $step;
        });

        return $km;
    }

    /**
     * Distance breakdown for a track: driving km, GPS gap km, ignored jumps/spikes, ignored parked drift,
     * and the tracker's own hardware <odometer> delta (when reported).
     */
    public static function summarize(iterable $rows, $previous = null): array
    {
        $firstOdo = null;
        $lastOdo = null;
        $buffered = [];

        foreach ($rows as $row) {
            $buffered[] = $row;
            $p = self::usable($row);
            if ($p && $p['odo'] !== null) {
                if ($firstOdo === null) {
                    $firstOdo = $p['odo'];
                }
                $lastOdo = $p['odo'];
            }
        }

        $hours = self::hourly($buffered, $previous);
        $out = [
            'drive'             => 0.0,
            'gap'               => 0.0,
            'total'             => 0.0,
            'ignored_jumps'     => 0,
            'ignored_jumps_km'  => 0.0,
            'ignored_parked_km' => 0.0,
            'odo_km'            => ($firstOdo !== null && $lastOdo !== null && $lastOdo >= $firstOdo)
                ? round($lastOdo - $firstOdo, 3)
                : null,
        ];

        foreach ($hours as $h) {
            $out['drive']             += $h['drive'];
            $out['gap']               += $h['gap'];
            $out['ignored_jumps']     += $h['ignored_jumps'];
            $out['ignored_jumps_km']  += $h['ignored_jumps_km'];
            $out['ignored_parked_km'] += $h['ignored_parked_km'];
        }

        $out['total'] = $out['drive'] + $out['gap'];

        return $out;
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
