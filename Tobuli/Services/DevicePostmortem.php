<?php

namespace Tobuli\Services;

/**
 * MotoTrack: "Device Postmortem" analysis for the admin page of the same name.
 *
 * Pure PHP: it gets one device's raw positions (oldest first) and works out what really happened - the real
 * distance, parked drift (fake locations while standing), points without GPS, impossible jumps, offline gaps and
 * late (stored offline) uploads. No database or Laravel calls, so it is covered by tests/Unit/DevicePostmortemTest.php.
 *
 * Distances are straight lines between points, in km (haversine).
 *
 * How the "real km" is counted:
 *  - only points with a GPS fix (valid) and real coordinates (not 0,0) are used;
 *  - the distance is measured from an "anchor": the last accepted point;
 *  - while the vehicle stands (this point AND the anchor at or below MOVING_SPEED) nothing is added and the anchor
 *    stays where the vehicle stopped, so GPS wandering while parked never adds km;
 *  - a move that would need more than MAX_SPEED km/h is a fake jump: not added, the anchor stays;
 *  - otherwise the distance from the anchor is added and the point becomes the new anchor.
 */
class DevicePostmortem
{
    const MOVING_SPEED = 3;    // km/h: at or below this the vehicle is treated as standing
    const MAX_SPEED    = 150;  // km/h: a move that needs more than this is impossible (a fake jump)
    const MIN_JUMP_KM  = 0.2;  // the impossible-jump check only applies to moves over 200 m (short hops are GPS noise)
    const DRIFT_KM     = 0.1;  // a standing vehicle "moving" more than 100 m from where it stopped = fake location
    const GAP_SECONDS  = 600;  // no data for 10+ minutes = the device was offline
    const LATE_SECONDS = 300;  // received 5+ minutes after its GPS time = stored offline and uploaded later
    const WEAK_SATS    = 4;    // fewer satellites than this = weak GPS
    const WEAK_HDOP    = 5;    // HDOP above this = weak GPS

    /**
     * @param array $points each: ['id', 'time', 'device_time', 'server_time', 'lat', 'lng', 'speed', 'valid',
     *                      'distance' (km, as stored by the system), 'params' (array from the "other" XML)], oldest first
     * @param int $gapSeconds no data for this long counts as an offline gap
     * @return array ['summary' => [...], 'rows' => [...], 'gaps' => [...], 'ignition' => [...], 'findings' => [...]]
     */
    public static function analyze(array $points, int $gapSeconds = self::GAP_SECONDS): array
    {
        $rows = [];
        $gaps = [];
        $ignition = [];

        $prev = null;     // previous point of any kind
        $anchor = null;   // last accepted GPS point: the start of the next real segment

        $s = [
            'points'          => 0,
            'gps_points'      => 0,
            'no_gps_points'   => 0,
            'zero_points'     => 0,
            'weak_points'     => 0,
            'late_points'     => 0,
            'drift_points'    => 0,
            'impossible'      => 0,
            'gaps'            => 0,
            'longest_gap_s'   => 0,
            'fake_gaps'       => 0,
            'fake_gap_km'     => 0.0,
            'max_drift_km'    => 0.0,
            'max_drift_time'  => null,
            'max_jump_km'     => 0.0,
            'real_km'         => 0.0,
            'raw_km'          => 0.0,
            'system_km'       => 0.0,
            'max_speed'       => 0.0,
            'first_time'      => null,
            'last_time'       => null,
            'sat_sum'         => 0,
            'sat_count'       => 0,
            'odometer_first'  => null,
            'odometer_last'   => null,
            'last_gps'        => null,
            'last_point'      => null,
        ];

        $lastIgnition = null;
        $lastGps = null; // previous GPS point, for the unfiltered "raw" sum

        foreach ($points as $p) {
            $lat = (float) ($p['lat'] ?? 0);
            $lng = (float) ($p['lng'] ?? 0);
            $speed = (float) ($p['speed'] ?? 0);
            $valid = ! empty($p['valid']);
            $zero = abs($lat) < 0.000001 && abs($lng) < 0.000001;
            $ts = strtotime((string) $p['time']);
            $params = is_array($p['params'] ?? null) ? $p['params'] : [];

            $sat = self::number($params, 'sat');
            $hdop = self::number($params, 'hdop');
            $flags = [];
            $jumpM = null;
            $gapS = null;
            $lateS = null;
            $addedKm = 0.0;

            $s['points']++;
            $s['first_time'] = $s['first_time'] ?? $p['time'];
            $s['last_time'] = $p['time'];
            $s['system_km'] += (float) ($p['distance'] ?? 0);

            if ($prev) {
                $gapS = $ts - $prev['ts'];
                if (! $zero && ! $prev['zero']) {
                    $jumpM = (int) round(self::km($prev['lat'], $prev['lng'], $lat, $lng) * 1000);
                }
                if ($gapS >= $gapSeconds) {
                    $flags[] = 'gap';
                    $s['gaps']++;
                    $s['longest_gap_s'] = max($s['longest_gap_s'], $gapS);
                }
            }

            if (! empty($p['device_time']) && ! empty($p['server_time'])) {
                $lateS = strtotime((string) $p['server_time']) - strtotime((string) $p['device_time']);
                if ($lateS >= self::LATE_SECONDS) {
                    $flags[] = 'late';
                    $s['late_points']++;
                }
            }

            if (! $valid) {
                $flags[] = 'no_gps';
                $s['no_gps_points']++;
            } else {
                $s['gps_points']++;
            }

            if ($zero) {
                $flags[] = 'zero';
                $s['zero_points']++;
            }

            if (($sat !== null && $sat < self::WEAK_SATS) || ($hdop !== null && $hdop > self::WEAK_HDOP)) {
                $flags[] = 'weak';
                $s['weak_points']++;
            }

            if ($valid && $sat !== null) {
                $s['sat_sum'] += $sat;
                $s['sat_count']++;
            }

            $odometer = self::number($params, 'odometer');
            if ($odometer !== null && $odometer > 0) {
                $s['odometer_first'] = $s['odometer_first'] ?? $odometer;
                $s['odometer_last'] = $odometer;
            }

            if (array_key_exists('ignition', $params)) {
                $on = in_array(strtolower((string) $params['ignition']), ['1', 'true', 'on'], true);
                if ($lastIgnition === null || $on !== $lastIgnition) {
                    $ignition[] = ['time' => $p['time'], 'on' => $on, 'lat' => $lat, 'lng' => $lng];
                }
                $lastIgnition = $on;
            }

            if ($valid && ! $zero) {
                $s['max_speed'] = max($s['max_speed'], $speed);

                if ($lastGps) {
                    $s['raw_km'] += self::km($lastGps['lat'], $lastGps['lng'], $lat, $lng);
                }
                $lastGps = ['lat' => $lat, 'lng' => $lng];

                $point = ['lat' => $lat, 'lng' => $lng, 'ts' => $ts, 'speed' => $speed];

                if ($anchor === null) {
                    $anchor = $point;
                } else {
                    $d = self::km($anchor['lat'], $anchor['lng'], $lat, $lng);
                    $dt = $ts - $anchor['ts'];
                    $needsKmh = $dt > 0 ? $d / ($dt / 3600) : INF;
                    $standing = $speed <= self::MOVING_SPEED && $anchor['speed'] <= self::MOVING_SPEED;

                    if ($d > self::MIN_JUMP_KM && $needsKmh > self::MAX_SPEED) {
                        $flags[] = 'impossible';
                        $s['impossible']++;
                        $s['max_jump_km'] = max($s['max_jump_km'], $d);
                    } elseif ($standing) {
                        if ($d > self::DRIFT_KM) {
                            $flags[] = 'drift';
                            $s['drift_points']++;
                            if ($d > $s['max_drift_km']) {
                                $s['max_drift_km'] = $d;
                                $s['max_drift_time'] = $p['time'];
                            }
                        }
                    } else {
                        $addedKm = $d;
                        $s['real_km'] += $d;
                        $anchor = $point;
                    }
                }

                $s['last_gps'] = ['time' => $p['time'], 'lat' => $lat, 'lng' => $lng];
            }

            $s['last_point'] = ['time' => $p['time'], 'lat' => $lat, 'lng' => $lng, 'valid' => $valid];

            if ($prev && $gapS !== null && $gapS >= $gapSeconds) {
                $movedKm = $jumpM === null ? null : round($jumpM / 1000, 2);
                $isFakeGap = false;
                $fakeReason = null;

                if ($movedKm !== null && $movedKm >= self::MIN_JUMP_KM) {
                    $prevOdo = $prev['odometer'] ?? null;
                    $curOdo  = ($odometer !== null && $odometer > 0) ? $odometer : null;
                    $odoInvalid = false;

                    if ($prevOdo !== null && $curOdo !== null && $prevOdo > 1000 && $curOdo > 1000) {
                        $odoDiffKm = ($curOdo - $prevOdo) / 1000.0;
                        if ($odoDiffKm <= 0.0 || ($gapS > 0 && ($odoDiffKm / ($gapS / 3600)) > self::MAX_SPEED)) {
                            $odoInvalid = true;
                        }
                    }

                    if (in_array('impossible', $flags, true)) {
                        $isFakeGap = true;
                        $fakeReason = 'impossible jump';
                    } elseif (in_array('drift', $flags, true) || ($speed <= self::MOVING_SPEED && ($prev['speed'] ?? 0) <= self::MOVING_SPEED)) {
                        $isFakeGap = true;
                        $fakeReason = 'parked / stale jump';
                    } elseif (! $valid) {
                        $isFakeGap = true;
                        $fakeReason = 'no GPS fix';
                    } elseif ($odoInvalid) {
                        $isFakeGap = true;
                        $fakeReason = 'odometer mismatch';
                    }
                }

                if ($isFakeGap) {
                    $flags[] = 'fake_gap';
                    $s['fake_gaps']++;
                    $s['fake_gap_km'] += $movedKm;
                }

                $gaps[] = [
                    'from'        => $prev['time'],
                    'to'          => $p['time'],
                    'seconds'     => $gapS,
                    'moved_km'    => $movedKm,
                    'is_fake'     => $isFakeGap,
                    'fake_reason' => $fakeReason,
                ];
            }

            $rows[] = [
                'id'          => $p['id'] ?? null,
                'time'        => $p['time'],
                'device_time' => $p['device_time'] ?? null,
                'server_time' => $p['server_time'] ?? null,
                'lat'         => $lat,
                'lng'         => $lng,
                'speed'       => round($speed),
                'valid'       => $valid,
                'sat'         => $sat,
                'hdop'        => $hdop,
                'ignition'    => array_key_exists('ignition', $params) ? (string) $params['ignition'] : null,
                'power'       => $params['power'] ?? ($params['battery'] ?? null),
                'jump_m'      => $jumpM,
                'gap_s'       => $gapS,
                'late_s'      => $lateS,
                'system_m'    => (int) round(((float) ($p['distance'] ?? 0)) * 1000),
                'real_m'      => (int) round($addedKm * 1000),
                'flags'       => $flags,
            ];

            $prev = [
                'lat'      => $lat,
                'lng'      => $lng,
                'ts'       => $ts,
                'zero'     => $zero,
                'time'     => $p['time'],
                'speed'    => $speed,
                'odometer' => ($odometer !== null && $odometer > 0) ? $odometer : null,
            ];
        }

        $s['avg_sat'] = $s['sat_count'] ? round($s['sat_sum'] / $s['sat_count'], 1) : null;
        $s['no_gps_pct'] = $s['points'] ? round($s['no_gps_points'] * 100 / $s['points'], 1) : 0;
        $s['odometer_km'] = ($s['odometer_first'] !== null && $s['odometer_last'] >= $s['odometer_first'])
            ? round(($s['odometer_last'] - $s['odometer_first']) / 1000, 2)
            : null;

        foreach (['real_km', 'raw_km', 'system_km', 'max_drift_km', 'max_jump_km', 'fake_gap_km'] as $key) {
            $s[$key] = round($s[$key], 2);
        }

        unset($s['sat_sum'], $s['sat_count']);

        usort($gaps, function ($a, $b) {
            return $b['seconds'] <=> $a['seconds'];
        });

        return [
            'summary'  => $s,
            'rows'     => $rows,
            'gaps'     => $gaps,
            'ignition' => $ignition,
            'findings' => self::findings($s, $gaps),
        ];
    }

    /**
     * Plain-language conclusions, worst first. level: 'bad' | 'warn' | 'ok'.
     */
    public static function findings(array $s, array $gaps): array
    {
        $out = [];

        if ($s['points'] === 0) {
            return [['level' => 'bad', 'text' => 'No data at all in this period: the device did not send anything (no power, no SIM balance / network, or switched off).']];
        }

        if ($s['drift_points'] > 0) {
            $out[] = ['level' => 'bad', 'text' => sprintf(
                'While standing, the location moved away from where the vehicle stopped %d time(s), up to %s km (at %s). These are fake locations caused by a weak GPS signal, not real movement.',
                $s['drift_points'], self::fmtKm($s['max_drift_km']), $s['max_drift_time']
            )];
        }

        if ($s['impossible'] > 0) {
            $out[] = ['level' => 'bad', 'text' => sprintf(
                '%d impossible jump(s) (would need more than %d km/h), the biggest %s km. They are not counted in the real distance.',
                $s['impossible'], self::MAX_SPEED, self::fmtKm($s['max_jump_km'])
            )];
        }

        if ($s['no_gps_pct'] >= 30) {
            $out[] = ['level' => 'bad', 'text' => sprintf('%s%% of points have no GPS fix. Check where the tracker and its GPS antenna are fitted (it needs a clear view of the sky).', $s['no_gps_pct'])];
        } elseif ($s['no_gps_pct'] >= 10) {
            $out[] = ['level' => 'warn', 'text' => sprintf('%s%% of points have no GPS fix (usually while parked under a roof or between buildings).', $s['no_gps_pct'])];
        }

        if ($s['zero_points'] > 0) {
            $out[] = ['level' => 'warn', 'text' => sprintf('%d point(s) at 0,0 (no location at all).', $s['zero_points'])];
        }

        $diff = $s['system_km'] - $s['real_km'];
        if ($diff > 1 && $s['system_km'] > $s['real_km'] * 1.1) {
            $out[] = ['level' => 'bad', 'text' => sprintf(
                'Reports count %s km but the real distance is %s km: %s km extra comes from fake moves (drift / jumps) being counted.',
                self::fmtKm($s['system_km']), self::fmtKm($s['real_km']), self::fmtKm($diff)
            )];
        } elseif (-$diff > 1 && $s['real_km'] > $s['system_km'] * 1.1) {
            $out[] = ['level' => 'warn', 'text' => sprintf(
                'Reports count %s km, less than the real %s km: some moves were not counted (for example after an offline gap).',
                self::fmtKm($s['system_km']), self::fmtKm($s['real_km'])
            )];
        }

        if ($s['fake_gaps'] > 0) {
            $out[] = ['level' => 'bad', 'text' => sprintf(
                '%d fake GPS gap(s) totalling %s km detected (parked/stale teleport or odometer mismatch). Excluded from real distance.',
                $s['fake_gaps'], self::fmtKm($s['fake_gap_km'])
            )];
        }

        if ($s['gaps'] > 0) {
            $out[] = ['level' => 'warn', 'text' => sprintf(
                '%d offline gap(s); the longest %s (%s to %s). The device sent nothing then: power cut, no network or sleep mode.',
                $s['gaps'], self::fmtDuration($s['longest_gap_s']), $gaps[0]['from'] ?? '-', $gaps[0]['to'] ?? '-'
            )];
        }

        if ($s['late_points'] > 0) {
            $out[] = ['level' => 'warn', 'text' => sprintf('%d point(s) arrived 5+ minutes after their GPS time: stored by the device while offline and uploaded later.', $s['late_points'])];
        }

        if ($s['avg_sat'] !== null && $s['avg_sat'] < self::WEAK_SATS + 2) {
            $out[] = ['level' => 'warn', 'text' => sprintf('Low satellites on average (%s). Weak GPS reception.', $s['avg_sat'])];
        }

        if (! $out) {
            $out[] = ['level' => 'ok', 'text' => 'No problem found: GPS fix, distance and data flow look normal in this period.'];
        }

        return $out;
    }

    /** Straight-line distance in km between two coordinates (haversine). */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0088;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    public static function fmtDuration(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        return $h > 0 ? "{$h}h {$m}m" : "{$m}m";
    }

    public static function fmtKm(float $km): string
    {
        return number_format($km, 2, '.', '');
    }

    private static function number(array $params, string $key): ?float
    {
        if (! isset($params[$key]) || ! is_numeric($params[$key])) {
            return null;
        }

        return (float) $params[$key];
    }
}
