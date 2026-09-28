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

        if (strtotime($from) > strtotime($to))
            throw new ValidationException(['id' => 'The "to" date/time must be later than the "from" date/time.']);

        $skipInvalid = $this->isTrue(Arr::get($this->data, 'skip_invalid', 1));

        $limit = (int) Arr::get($this->data, 'limit', self::DEFAULT_LIMIT);
        $limit = max(1, min($limit, self::MAX_LIMIT));

        // whole days: every position whose date falls between the selected From and To dates (inclusive)
        $fromDay = date('Y-m-d', strtotime($this->data['from_date']));
        $toDay   = date('Y-m-d', strtotime($this->data['to_date']));

        try {
            $query = $device->positions()
                ->whereDate('time', '>=', $fromDay)
                ->whereDate('time', '<=', $toDay)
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
                'timestamp' => strtotime($position->time),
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
