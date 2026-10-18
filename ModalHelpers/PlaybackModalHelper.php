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

        // The range is picked in local time (Bangladesh, config app.timezone); positions are stored in UTC.
        $utcFrom = $this->toUtc($this->data['from_date'], Arr::get($this->data, 'from_time'), false);
        $utcTo   = $this->toUtc($this->data['to_date'], Arr::get($this->data, 'to_time'), true);

        if ($utcFrom > $utcTo)
            throw new ValidationException(['id' => 'The "to" date/time must be later than the "from" date/time.']);

        $skipInvalid = $this->isTrue(Arr::get($this->data, 'skip_invalid', 1));

        $limit = (int) Arr::get($this->data, 'limit', self::DEFAULT_LIMIT);
        $limit = max(1, min($limit, self::MAX_LIMIT));

        try {
            // From the local start to the local end (default 12:00 AM - 11:59 PM), both turned into UTC like the
            // positions. (Comparing UTC dates instead cut off 12:00 AM - 5:59 AM and added the next morning.)
            $query = $device->positions()
                ->where('time', '>=', $utcFrom)
                ->where('time', '<=', $utcTo)
                ->orderBy('time', 'asc')
                ->orderBy('id', 'asc');

            $total = (clone $query)->count();

            $rows = $query->limit($limit)->get();
        } catch (\Exception $e) {
            $rows = collect();
            $total = 0;
        }

        $points = [];
        $bounds = [
            'min_lat' => null,
            'max_lat' => null,
            'min_lng' => null,
            'max_lng' => null,
        ];

        foreach ($rows as $position) {
            $lat = $position->latitude;
            $lng = $position->longitude;

            if ($skipInvalid && $this->isEmptyPoint($lat, $lng))
                continue;

            $other = parseXMLToArray($position->other);

            $points[] = [
                'id'        => (int) $position->id,
                'time'      => Formatter::time()->human($position->time),
                'raw_time'  => Formatter::time()->convert($position->time),
                // kept as it was: the web Playback page converts it with its own offset
                'timestamp' => strtotime($position->time),
                // the true moment (positions.time is UTC; PHP runs in Asia/Dhaka, so plain strtotime is 6 hours early).
                // The mobile app uses this one.
                'utc_timestamp' => strtotime($position->time . ' UTC'),
                'lat'       => $lat,
                'lng'       => $lng,
                'speed'     => (int) Formatter::speed()->format($device->getSpeed($position)),
                'altitude'  => is_null($position->altitude) ? null : (float) $position->altitude,
                'course'    => is_null($position->course) ? null : (int) $position->course,
                'ignition'  => $this->parseIgnition($other),
                'valid'     => (bool) $position->valid,
            ];

            $bounds['min_lat'] = is_null($bounds['min_lat']) ? (float) $lat : min($bounds['min_lat'], (float) $lat);
            $bounds['max_lat'] = is_null($bounds['max_lat']) ? (float) $lat : max($bounds['max_lat'], (float) $lat);
            $bounds['min_lng'] = is_null($bounds['min_lng']) ? (float) $lng : min($bounds['min_lng'], (float) $lng);
            $bounds['max_lng'] = is_null($bounds['max_lng']) ? (float) $lng : max($bounds['max_lng'], (float) $lng);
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
            'truncated'   => $total > $limit,
            'limit'       => $limit,
            'duration'    => $duration,
            'bounds'      => $bounds,
            'speed_factor' => $count > 1 ? round($duration / ($count - 1), 2) : 0,
            'points'      => $points,
        ];
    }

    /**
     * A local date + time (as picked in the app or the web page) as a UTC 'Y-m-d H:i:s' text, to compare with
     * positions.time. An end time without seconds runs to the end of that minute (23:59 -> 23:59:59).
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

        $local->setTimezone(new \DateTimeZone('UTC'));

        return $local->format('Y-m-d H:i:s');
    }

    private function isEmptyPoint($lat, $lng)
    {
        if (is_null($lat) || is_null($lng) || $lat === '' || $lng === '')
            return true;

        return ((float) $lat == 0 && (float) $lng == 0);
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
}
