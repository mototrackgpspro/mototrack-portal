<?php namespace Tobuli\Services;

use Illuminate\Support\Facades\Cache;
use Tobuli\Entities\Device;

/**
 * Distance a vehicle travelled today and since its GPS was installed.
 *
 * "Installed" is devices.installation_date, a DATE column ('0000-00-00' = not set). While it is not set,
 * every stored position counts and the earliest position date is reported instead.
 * Positions removed by the clean-up commands cannot be counted, so the total only covers what is stored.
 */
class DeviceDistanceTotals
{
    // Everything before today's start changes rarely, so it is cached; only today is read live.
    const BEFORE_TODAY_TTL = 3600;

    // Same rules as the trip report (DistanceReportController::buildTrips), so the app and the report agree
    const MOVE_SPEED   = 3;    // km/h: a step counts as driving when either end is faster than this
    const GAP_SECONDS  = 300;  // a pause longer than this counts only if the vehicle moved GAP_MOVE_KM or more
    const GAP_MOVE_KM  = 0.2;
    const MAX_JUMP_KMH = 150;  // a step that would need more than this is a GPS jump and is skipped
    const TODAY_TTL    = 60;   // seconds; the app asks often, positions arrive every few seconds

    /**
     * Km travelled today (from 00:00 report time), measured from the coordinates like the trip report.
     * Not SUM(positions.distance): some trackers store a running trip total in that column, and adding up a running
     * total made "today" many times too large (124.3 km instead of about 16 km).
     * Used by the app's today_travel (GET /vehicle-details).
     */
    public function todayKm(Device $device): float
    {
        // MotoTrack: the shared calculation (Tobuli\Services\DeviceDistance), so the app, Playback and the reports agree
        return $this->cached('device-today-km:v2:' . $device->id . ':' . date('Y-m-d'), function () use ($device) {
            return DeviceDistance::instance()->todayKm($device);
        });
    }

    /** GPS odometer: km since the tracker was installed (see DeviceDistance::odometerKm). Used by the app. */
    public function odometerKm(Device $device): float
    {
        return $this->cached('device-odometer-km:v1:' . $device->id, function () use ($device) {
            return DeviceDistance::instance()->odometerKm($device);
        });
    }

    /** the app asks often: keep a value for TODAY_TTL seconds; works without the cache too */
    protected function cached(string $key, callable $compute): float
    {
        try {
            return (float) Cache::remember($key, self::TODAY_TTL, function () use ($compute) {
                try {
                    return $compute();
                } catch (\Exception $e) {
                    return 0.0;
                }
            });
        } catch (\Exception $e) {
            try {
                return (float) $compute();
            } catch (\Exception $e) {
                return 0.0;
            }
        }
    }

    /** Km along the points, counting driving steps and real moves across pauses, skipping GPS jumps. */
    protected function kmFromPoints($positions): float
    {
        $km = 0.0;
        $previous = null;
        $skipped = 0; // jumps skipped in a row

        foreach ($positions as $point) {
            $lat = (float) $point->latitude;
            $lng = (float) $point->longitude;

            if ($point->latitude === null || $point->longitude === null || ($lat == 0 && $lng == 0)) {
                continue;
            }

            if ($previous) {
                $seconds = strtotime($point->time) - strtotime($previous->time);
                $stepKm  = $this->haversine((float) $previous->latitude, (float) $previous->longitude, $lat, $lng);
                $isJump  = $seconds > 0 && $stepKm / ($seconds / 3600) > self::MAX_JUMP_KMH;

                if ($isJump && $skipped < 3) {
                    $skipped++;
                    continue; // keep the previous point, so the vehicle is measured from where it really was
                }

                if ($isJump) {
                    // three jumps in a row to the same area: it is the old point that was wrong, so restart from here
                    $skipped = 0;
                    $previous = $point;
                    continue;
                }

                $skipped = 0;

                if ($seconds > self::GAP_SECONDS) {
                    $counts = $stepKm >= self::GAP_MOVE_KM;
                } else {
                    $counts = round((float) $previous->speed) > self::MOVE_SPEED || round((float) $point->speed) > self::MOVE_SPEED;
                }

                if ($counts) {
                    $km += $stepKm;
                }
            }

            $previous = $point;
        }

        return $km;
    }

    /** Straight-line km between two coordinates. */
    protected function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Start of today (00:00 in report time), as stored position time. */
    protected function todayStart(): string
    {
        return \App\Support\ReportTime::from(
            \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d') . ' 00:00:00'
        );
    }

    /**
     * today_km: km since 00:00 today; total_km: the GPS odometer (km since the tracker was installed), both by the
     * shared calculation (Tobuli\Services\DeviceDistance, same as Playback). The old SUM(positions.distance) was
     * too high for trackers that upload saved points late, and only covered the last 90 days.
     */
    public function forDevice(Device $device): array
    {
        $result = ['today_km' => 0.0, 'total_km' => 0.0, 'total_since' => null, 'total_source' => 'none'];

        if (!$device->traccar) {
            return $result;
        }

        try {
            $service = DeviceDistance::instance();

            $result['today_km'] = $service->todayKm($device);
            $result['total_km'] = $service->odometerKm($device);
        } catch (\Exception $e) {
            return $result;
        }

        $install = $this->installationDate($device);

        if ($install) {
            $result['total_since']  = $install;
            $result['total_source'] = 'installation_date';
        } else {
            $first = null;

            try {
                $first = $device->traccar->positions()->min('time');
            } catch (\Exception $e) {
                // optional
            }

            $since = DeviceDistance::instance()->countingSince($device) ?: ($first ? substr($first, 0, 10) : null);

            if ($since) {
                $result['total_since']  = \App\Support\ReportTime::show($since . ' 00:00:00', 'Y-m-d');
                $result['total_source'] = 'first_position';
            }
        }

        return $result;
    }

    /** 'Y-m-d' of the installation date, or null when it is empty / '0000-00-00'. */
    protected function installationDate(Device $device): ?string
    {
        // The report controllers load a few columns only, so read it separately when it is missing.
        if (array_key_exists('installation_date', $device->getAttributes())) {
            $value = $device->installation_date;
        } else {
            $value = Device::query()->whereKey($device->id)->value('installation_date');
        }

        $value = substr((string) $value, 0, 10);

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || $m[1] === '0000' || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $value;
    }
}
