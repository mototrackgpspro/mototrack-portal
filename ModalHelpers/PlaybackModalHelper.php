<?php namespace ModalHelpers;

use CustomFacades\Repositories\DeviceRepo;
use CustomFacades\Validators\PlaybackFormValidator;
use Illuminate\Support\Arr;
use Tobuli\Entities\Device;
use Tobuli\Exceptions\ValidationException;
use Formatter;

class PlaybackModalHelper extends ModalHelper
{
    const DEFAULT_LIMIT = 5000;
    const MAX_LIMIT     = 20000;

    public function getDevice()
    {
        /** @var Device $device */
        $device = DeviceRepo::find($this->data['device_id']);

        $this->checkException('devices', 'own', $device);

        if ($device->isExpired())
            throw new ValidationException(['id' => trans('front.expired')]);

        return $device;
    }

    public function get()
    {
        PlaybackFormValidator::validate('create', $this->data);

        $this->checkException('history', 'view');

        $device = $this->getDevice();

        $from = Formatter::time()->reverse($this->data['from_date'] . ' ' . $this->data['from_time']);
        $to   = Formatter::time()->reverse($this->data['to_date'] . ' ' . $this->data['to_time']);

        // The range is picked in Bangladesh time, and the positions are stored in Bangladesh time too (the database
        // and Traccar run on Asia/Dhaka), so the range is compared as it is. (The names say "utc" for history only.)
        $utcFrom = $this->toUtc($this->data['from_date'], Arr::get($this->data, 'from_time'), false);
        $utcTo   = $this->toUtc($this->data['to_date'], Arr::get($this->data, 'to_time'), true);

        if ($utcFrom > $utcTo)
            throw new ValidationException(['id' => 'The "to" date/time must be later than the "from" date/time.']);

        $skipInvalid = $this->isTrue(Arr::get($this->data, 'skip_invalid', 1));

        $limit = (int) Arr::get($this->data, 'limit', self::DEFAULT_LIMIT);
        $limit = max(1, min($limit, self::MAX_LIMIT));

        // A tracker whose clock is set to local time (GMT+6 from the factory) stores every position hours "in the
        // future". Find how far ahead it is, read that much further, and put every point back at its true time.
        $aheadSeconds = $this->clockAheadSeconds($device, $utcFrom, $utcTo);
        $queryTo = $aheadSeconds > 0
            ? date('Y-m-d H:i:s', strtotime($utcTo) + $aheadSeconds)
            : $utcTo;

        try {
            // From the local start to the local end (default 12:00 AM - 11:59 PM), in Bangladesh time like the
            // stored positions.
            $query = $device->positions()
                ->where('time', '>=', $utcFrom)
                ->where('time', '<=', $queryTo)
                ->orderBy('time', 'asc')
                ->orderBy('id', 'asc');

            $total = (clone $query)->count();

            // More points than the limit: keep every n-th point over the WHOLE range (plus the first and the last)
            // instead of cutting the route off after the first `limit` points.
            $stride = $total > $limit ? (int) ceil($total / $limit) : 1;

            if ($stride > 1) {
                $sampled = (clone $query)->whereRaw('MOD(id, ?) = 0', [$stride])->limit($limit)->get();
                $firstRow = (clone $query)->first();
                $lastRow = (clone $query)->reorder()->orderBy('time', 'desc')->orderBy('id', 'desc')->first();

                $rows = collect([$firstRow])->merge($sampled)->push($lastRow)->filter()->unique('id')
                    ->sortBy([['time', 'asc'], ['id', 'asc']])->values();
            } else {
                $rows = $query->limit($limit)->get();
            }
        } catch (\Exception $e) {
            $rows = collect();
            $total = 0;
            $stride = 1;
        }

        $points = [];
        $bounds = [
            'min_lat' => null,
            'max_lat' => null,
            'min_lng' => null,
            'max_lng' => null,
        ];

        // Engine on/off for every point: the vehicle's own Engine sensor (the same setting the web panel uses for
        // "Engine on / off"), or the tracker's raw ignition / ACC flag when the vehicle has no engine sensor.
        $engineSensor = null;
        try {
            $engineSensor = $device->getEngineSensor();
        } catch (\Throwable $e) {
            $engineSensor = null;
        }

        foreach ($rows as $position) {
            $lat = $position->latitude;
            $lng = $position->longitude;

            if ($skipInvalid && $this->isEmptyPoint($lat, $lng))
                continue;

            // the true moment of the point (UTC), and only the points inside the asked range
            $time = $this->trueTime($position, $aheadSeconds);

            if ($time < $utcFrom || $time > $utcTo)
                continue;

            $other = parseXMLToArray($position->other);

            $points[] = [
                'id'        => (int) $position->id,
                'time'      => Formatter::time()->human($time),
                'raw_time'  => Formatter::time()->convert($time),
                // kept as it was: the web Playback page converts it with its own offset
                'timestamp' => strtotime($time),
                // the true moment: positions.time is Bangladesh time, the same clock PHP runs on, so a plain
                // strtotime() is right (reading it as UTC made playback 6 hours late). The mobile app uses this one.
                'utc_timestamp' => strtotime($time),
                'lat'       => $lat,
                'lng'       => $lng,
                'speed'     => (int) Formatter::speed()->format($device->getSpeed($position)),
                'altitude'  => is_null($position->altitude) ? null : (float) $position->altitude,
                'course'    => is_null($position->course) ? null : (int) $position->course,
                'ignition'  => $this->engineState($engineSensor, $position, $other),
                'valid'     => (bool) $position->valid,
            ];

            $bounds['min_lat'] = is_null($bounds['min_lat']) ? (float) $lat : min($bounds['min_lat'], (float) $lat);
            $bounds['max_lat'] = is_null($bounds['max_lat']) ? (float) $lat : max($bounds['max_lat'], (float) $lat);
            $bounds['min_lng'] = is_null($bounds['min_lng']) ? (float) $lng : min($bounds['min_lng'], (float) $lng);
            $bounds['max_lng'] = is_null($bounds['max_lng']) ? (float) $lng : max($bounds['max_lng'], (float) $lng);
        }

        // in true time order (a clock corrected part way through the range would otherwise jump back)
        if ($aheadSeconds > 0) {
            usort($points, function ($a, $b) {
                return $a['utc_timestamp'] <=> $b['utc_timestamp'] ?: $a['id'] <=> $b['id'];
            });
        }

        // MotoTrack: drop invalid LBS/unfixed jumps, impossible >150 km/h GPS teleports, and 1-point out-and-back
        // spikes so neither the web Playback nor the mobile app draws fake straight lines across the map.
        if (count($points) > 1) {
            $points = $this->filterJumpPoints($points);
            $bounds = [
                'min_lat' => null,
                'max_lat' => null,
                'min_lng' => null,
                'max_lng' => null,
            ];
            foreach ($points as $pt) {
                $lat = (float) $pt['lat'];
                $lng = (float) $pt['lng'];
                $bounds['min_lat'] = is_null($bounds['min_lat']) ? $lat : min($bounds['min_lat'], $lat);
                $bounds['max_lat'] = is_null($bounds['max_lat']) ? $lat : max($bounds['max_lat'], $lat);
                $bounds['min_lng'] = is_null($bounds['min_lng']) ? $lng : min($bounds['min_lng'], $lng);
                $bounds['max_lng'] = is_null($bounds['max_lng']) ? $lng : max($bounds['max_lng'], $lng);
            }
        }

        // MotoTrack: if the vehicle never drove in this period (every point <= 3 km/h and every step < 200 m),
        // collapse stationary jitter points to the latest location so Playback does not draw a fake straight line.
        if (count($points) > 1) {
            $hasRealMove = false;
            $prevPt = null;
            foreach ($points as $pt) {
                if ($pt['speed'] > \Tobuli\Services\TrackDistance::MOVE_SPEED) {
                    $hasRealMove = true;
                    break;
                }
                if ($prevPt && \Tobuli\Services\TrackDistance::haversine((float) $prevPt['lat'], (float) $prevPt['lng'], (float) $pt['lat'], (float) $pt['lng']) >= \Tobuli\Services\TrackDistance::GAP_MOVE_KM) {
                    $hasRealMove = true;
                    break;
                }
                $prevPt = $pt;
            }
            if (!$hasRealMove) {
                $lastPt = end($points);
                $points = [$lastPt];
                $bounds = [
                    'min_lat' => (float) $lastPt['lat'],
                    'max_lat' => (float) $lastPt['lat'],
                    'min_lng' => (float) $lastPt['lng'],
                    'max_lng' => (float) $lastPt['lng'],
                ];
            }
        }

        // MotoTrack: the last point before the range - the Playback page measures the first point from it, the same as
        // the reports and the app (Tobuli\Services\TrackDistance), so a drive while the tracker was offline is counted
        $previous = null;

        if ($aheadSeconds <= 0) {
            try {
                $prev = \Tobuli\Services\DeviceDistance::previousPoint($device, $utcFrom);

                if ($prev) {
                    $previous = [
                        'lat'       => (float) $prev->latitude,
                        'lng'       => (float) $prev->longitude,
                        'timestamp' => strtotime($prev->time),
                        'speed'     => (int) round((float) $prev->speed),
                        'time'      => Formatter::time()->human($prev->time),
                    ];
                }
            } catch (\Throwable $e) {
                $previous = null;
            }
        }

        // MotoTrack: the period's km from EVERY point, by the same rules and the same numbers as the reports and the app
        // (Tobuli\Services\DeviceDistance). When the tracker's clock ran ahead, compute from the corrected points so
        // the mobile app and web never show stale unshifted km.
        $distance = null;

        if ($aheadSeconds <= 0) {
            try {
                $distance = \Tobuli\Services\DeviceDistance::instance()->total($device, $utcFrom, $utcTo);
            } catch (\Throwable $e) {
                $distance = null;
            }
        } else {
            $shiftedRows = array_map(function ($pt) {
                return [
                    'time'      => date('Y-m-d H:i:s', $pt['utc_timestamp']),
                    'latitude'  => $pt['lat'],
                    'longitude' => $pt['lng'],
                    'speed'     => $pt['speed'],
                    'valid'     => $pt['valid'] ? 1 : 0,
                ];
            }, $points);
            $s = \Tobuli\Services\TrackDistance::summarize($shiftedRows);
            $distance = ['km' => round($s['total'], 2), 'gap_km' => round($s['gap'], 2)];
        }

        $count = count($points);

        $first = $count ? $points[0]['timestamp'] : null;
        $last  = $count ? $points[$count - 1]['timestamp'] : null;

        $duration = ($first !== null && $last !== null) ? ($last - $first) : 0;

        return [
            'device' => [
                'id'   => (int) $device->id,
                'name' => $device->name,
                'imei' => $device->imei,
            ],
            'range' => [
                'from' => Formatter::time()->human($from),
                'to'   => Formatter::time()->human($to),
            ],
            'count'       => $count,
            'total'       => (int) $total,
            // a long range is thinned out over its whole length (see $stride), so the route is never cut off
            'truncated'   => false,
            'sampled'     => $stride > 1,
            'sample_every' => $stride,
            'limit'       => $limit,
            'duration'    => $duration,
            'bounds'      => $bounds,
            'speed_factor' => $count > 1 ? round($duration / ($count - 1), 2) : 0,
            // > 0 when the tracker's clock runs ahead (its times were corrected by this many seconds)
            'clock_ahead_seconds' => $aheadSeconds,
            'previous'    => $previous,
            // ['km' => total, 'gap_km' => part of it while the GPS was offline], or null (see above)
            'distance'    => $distance,
            'points'      => $points,
        ];
    }

    /**
     * A local date + time (as picked in the app or the web page) as a 'Y-m-d H:i:s' text in Bangladesh time, to
     * compare with positions.time (stored in Bangladesh time). The name is kept from when positions were UTC. An end time without seconds runs to the end of that minute (23:59 -> 23:59:59).
     * An empty time is the start (00:00) or the end (23:59) of the day.
     */
    private function toUtc($date, $time, $isEnd)
    {
        $time = trim((string) $time);
        if ($time === '')
            $time = $isEnd ? '23:59' : '00:00';

        try {
            $local = new \DateTime(trim((string) $date) . ' ' . $time, new \DateTimeZone(config('app.timezone') ?: 'UTC'));
        } catch (\Exception $e) {
            throw new ValidationException(['id' => 'The date or time is not valid.']);
        }

        if ($isEnd && ! preg_match('/\d{1,2}:\d{2}:\d{2}/', $time))
            $local->modify('+59 seconds');

        return $local->format('Y-m-d H:i:s');
    }

    /**
     * How many seconds the tracker's clock runs ahead, 0 when it is right.
     * A point can never be received before it happened, so `time` later than `server_time` (when the server got it)
     * means a wrong clock. The usual cause is a tracker set to GMT+6, so the answer is rounded to whole half hours
     * and the most common value of the latest points is used (one clock for the whole range).
     */
    private function clockAheadSeconds($device, $utcFrom, $utcTo)
    {
        try {
            $latestTo = date('Y-m-d H:i:s', strtotime($utcTo) + 14 * 3600);

            $rows = $device->positions()
                ->where('time', '>=', $utcFrom)
                ->where('time', '<=', $latestTo)
                ->whereNotNull('server_time')
                ->orderBy('id', 'desc')
                ->limit(50)
                ->get(['time', 'server_time']);
        } catch (\Throwable $e) {
            return 0;
        }

        $counts = [];

        foreach ($rows as $row) {
            $ahead = $this->secondsAhead($row);

            if ($ahead > 0)
                $counts[$ahead] = ($counts[$ahead] ?? 0) + 1;
        }

        // only when most of the latest points agree (a few odd points are not a wrong clock)
        if (!$counts || max($counts) * 2 < count($rows))
            return 0;

        arsort($counts);

        return (int) array_key_first($counts);
    }

    /** Seconds a position's `time` is ahead of when it was received, rounded to half hours; 0 when not ahead. */
    private function secondsAhead($position)
    {
        if (empty($position->server_time) || empty($position->time))
            return 0;

        // both are Bangladesh time (Traccar and the database run on Asia/Dhaka)
        $ahead = strtotime($position->time) - strtotime($position->server_time);

        // up to 10 minutes is normal clock drift / network time
        if ($ahead <= 600)
            return 0;

        return (int) (round($ahead / 1800) * 1800);
    }

    /** The true time of a position ('Y-m-d H:i:s', Bangladesh time like the stored positions). */
    private function trueTime($position, $aheadSeconds)
    {
        if ($aheadSeconds <= 0 || $this->secondsAhead($position) <= 0)
            return $position->time;

        return date('Y-m-d H:i:s', strtotime($position->time) - $aheadSeconds);
    }

    private function isEmptyPoint($lat, $lng)
    {
        if (is_null($lat) || is_null($lng) || $lat === '' || $lng === '')
            return true;

        return ((float) $lat == 0 && (float) $lng == 0);
    }

    /**
     * Engine on (true) / off (false) at one position, or null when it is not known.
     */
    private function engineState($engineSensor, $position, $other)
    {
        if ($engineSensor) {
            try {
                // false = only this position's own data, never the sensor's last known value
                $value = $engineSensor->getValue($position->other, false);

                if (!is_null($value) && $value !== '' && $value !== '-')
                    return $this->isTrue($value);
            } catch (\Throwable $e) {
                // fall back to the raw flag below
            }
        }

        return $this->parseIgnition($other);
    }

    private function parseIgnition($other)
    {
        if (empty($other) || !is_array($other))
            return null;

        foreach (['ignition', 'Ignition', 'acc', 'Acc'] as $key) {
            if (array_key_exists($key, $other))
                return $this->isTrue($other[$key]);
        }

        return null;
    }

    private function isTrue($value)
    {
        if (is_string($value))
            return in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true);

        return (bool) $value;
    }

    /**
     * MotoTrack: remove GPS jump/teleport glitches and invalid (valid=0) off-position points from Playback so the
     * route never draws fake straight lines across the map. Uses the same 150 km/h + 3-point reanchor and out-and-back
     * spike rules as TrackDistance.
     */
    protected function filterJumpPoints(array $points): array
    {
        $toTd = function (array $pt): array {
            return [
                'ts'    => (int) $pt['utc_timestamp'],
                'lat'   => (float) $pt['lat'],
                'lng'   => (float) $pt['lng'],
                'speed' => (float) ($pt['speed'] ?? 0),
            ];
        };

        $clean = [];
        $lastGoodTd = null;
        $pendingTd = null;
        $pendingRun = 0;

        foreach ($points as $pt) {
            $ptTd = $toTd($pt);

            // Drop unfixed (valid=0) points that jump > 50m away from the last good GPS fix (e.g. cell-tower LBS)
            if (empty($pt['valid']) && $lastGoodTd !== null) {
                $dist = \Tobuli\Services\TrackDistance::haversine($lastGoodTd['lat'], $lastGoodTd['lng'], $ptTd['lat'], $ptTd['lng']);
                if ($dist > \Tobuli\Services\TrackDistance::SAME_TIME_KM) {
                    continue;
                }
            }

            if ($lastGoodTd === null) {
                $clean[] = $pt;
                $lastGoodTd = $ptTd;
                continue;
            }

            if (\Tobuli\Services\TrackDistance::isJump($lastGoodTd, $ptTd)) {
                $pendingRun = ($pendingTd && !\Tobuli\Services\TrackDistance::isJump($pendingTd, $ptTd)) ? $pendingRun + 1 : 1;
                $pendingTd = $ptTd;

                if ($pendingRun >= \Tobuli\Services\TrackDistance::REANCHOR_POINTS) {
                    $clean[] = $pt;
                    $lastGoodTd = $ptTd;
                    $pendingTd = null;
                    $pendingRun = 0;
                }
                continue;
            }

            $pendingTd = null;
            $pendingRun = 0;

            $clean[] = $pt;
            $lastGoodTd = $ptTd;
        }

        // Second pass: drop 1-point out-and-back GPS spikes (A -> B -> C where B jumps off-road and snaps back)
        $n = count($clean);
        if ($n < 3) {
            return $clean;
        }

        $result = [$clean[0]];
        for ($i = 1; $i < $n - 1; $i++) {
            $a = $toTd($result[count($result) - 1]);
            $b = $toTd($clean[$i]);
            $c = $toTd($clean[$i + 1]);
            if (\Tobuli\Services\TrackDistance::isOutAndBackSpike($a, $b, $c)) {
                continue;
            }
            $result[] = $clean[$i];
        }
        $result[] = $clean[$n - 1];

        return $result;
    }
}
