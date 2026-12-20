<?php namespace Tobuli\Services;

use Illuminate\Support\Facades\DB;

/**
 * MotoTrack: matches a vehicle's km to its dashboard odometer.
 *
 * A dashboard counts wheel turns and GPS measures the ground, so the two differ by a few percent, differently for
 * every vehicle. From dashboard readings entered for a vehicle the factor is calculated as
 * (dashboard km between the first and last reading) / (GPS km in the same time), and every km of that vehicle
 * (Playback, reports, app, odometer - all periods) is multiplied by it. Without enough readings it is 1.
 * Stored positions and hourly totals are never changed.
 */
class KmCalibration
{
    const TABLE = 'device_odometer_readings';

    /** GPS km needed between the first and last reading (a dashboard shows whole km, short distances mislead) */
    const MIN_KM = 300;

    /** a factor further than this from 1 is not believed (mistyped reading, missing GPS data) */
    const MAX_DEVIATION = 0.10;

    /** readings are read again after this many seconds (long-running workers) */
    const CACHE_SECONDS = 60;

    /** @var array|null [device_id => factor] */
    protected static $factors;
    protected static $loadedAt = 0;

    public static function factor(int $deviceId): float
    {
        if (self::$factors === null || time() - self::$loadedAt > self::CACHE_SECONDS) {
            self::$loadedAt = time();
            self::$factors = [];

            try {
                // only a few rows per vehicle: one query serves reports over every vehicle
                $rows = DB::table(self::TABLE)->orderBy('read_at')->orderBy('id')->get();

                foreach ($rows->groupBy('device_id') as $id => $readings) {
                    self::$factors[(int) $id] = self::calculate($readings->all())['factor'];
                }
            } catch (\Throwable $e) {
                // no database (unit tests) or the table is not there yet (during a deploy): no correction
            }
        }

        return self::$factors[$deviceId] ?? 1.0;
    }

    public static function forget(): void
    {
        self::$factors = null;
    }

    /**
     * $readings in time order (odometer_km, gps_km). 'status': 'ok', 'short' (not enough km yet) or 'implausible'.
     */
    public static function calculate(array $readings): array
    {
        $dash = 0.0;
        $gps = 0.0;

        for ($i = 1; $i < count($readings); $i++) {
            $dash += $readings[$i]->odometer_km - $readings[$i - 1]->odometer_km;
            $gps  += (float) $readings[$i]->gps_km;
        }

        $result = ['factor' => 1.0, 'dash_km' => $dash, 'gps_km' => $gps, 'status' => 'short'];

        if ($gps < self::MIN_KM) {
            return $result;
        }

        $factor = $dash / $gps;

        if (abs($factor - 1) > self::MAX_DEVIATION) {
            $result['status'] = 'implausible';
        } else {
            $result['status'] = 'ok';
            $result['factor'] = round($factor, 4);
        }

        return $result;
    }
}
