<?php namespace ModalHelpers;

use CustomFacades\Repositories\DeviceRepo;
use CustomFacades\Validators\AlertApiFormValidator;
use Illuminate\Support\Arr;
use Tobuli\Entities\Device;
use Tobuli\Entities\Event;
use Tobuli\Exceptions\ValidationException;
use Formatter;

class AlertApiModalHelper extends ModalHelper
{
    const DEFAULT_LIMIT = 5000;
    const MAX_LIMIT     = 20000;

    /**
     * Device sensor types. Note the application spells braking as "breaking".
     */
    const SENSOR_HARSH_ACCELERATION = 'harsh_acceleration';
    const SENSOR_HARSH_BREAKING     = 'harsh_breaking';

    const POSITION_COLUMNS = [
        'id', 'time', 'latitude', 'longitude', 'speed', 'altitude', 'sensors_values', 'valid',
    ];

    /**
     * Overspeed alerts.
     *
     * Reads real events of type "overspeed" first. Those only exist when an
     * Overspeed alert was configured on the device, so when nothing is found
     * and the caller supplied speed_threshold the positions are scanned instead.
     */
    public function overspeed()
    {
        AlertApiFormValidator::validate('overspeed', $this->data);

        $this->checkException('events', 'view');

        $device = $this->getDevice();
        $range  = $this->getRange();
        $limit  = $this->getLimit();

        $threshold = null;

        if (isset($this->data['speed_threshold']) && $this->data['speed_threshold'] !== '') {
            $threshold = (float) Formatter::speed()->reverse($this->data['speed_threshold']);
        }

        $alerts = [];
        $total  = 0;
        $source = 'events';
        $truncated = false;

        $events = $this->getOverspeedEvents($device, $range, $limit);

        if ($events->isNotEmpty()) {
            if ($events->count() > $limit) {
                $truncated = true;
                $events    = $events->take($limit);
            }

            $total  = $events->count();
            $source = 'events';

            foreach ($events as $event) {
                $alerts[] = $this->formatEvent($event);
            }
        } elseif ($threshold !== null && $threshold > 0) {
            $source = 'positions';

            $positions = $this->getPositions($device, $range, $limit);

            foreach ($positions as $position) {
                $speed = (float) $device->getSpeed($position);

                if (round($speed) <= round($threshold))
                    continue;

                if ($this->isEmptyPoint($position->latitude, $position->longitude))
                    continue;

                $alerts[] = $this->formatPosition($position, $speed, [
                    'threshold' => (int) Formatter::speed()->format($this->data['speed_threshold']),
                    'source'    => 'position',
                ]);
            }

            $total    = count($alerts);
            $truncated = $positions->count() >= $limit;
        }

        return $this->envelope($device, $range, $alerts, $total, $truncated, $limit, [
            'source'           => $source,
            'sensor_configured' => null,
        ]);
    }

    public function harshAcceleration()
    {
        return $this->harsh(self::SENSOR_HARSH_ACCELERATION, 'harsh_acceleration');
    }

    public function harshBraking()
    {
        return $this->harsh(self::SENSOR_HARSH_BREAKING, 'harsh_braking');
    }

    /**
     * Harsh acceleration / braking are device sensors evaluated per position
     * and stored inside positions.sensors_values, not events.
     */
    private function harsh($sensorType, $rule)
    {
        AlertApiFormValidator::validate($rule, $this->data);

        $this->checkException('events', 'view');

        $device = $this->getDevice();
        $range  = $this->getRange();
        $limit  = $this->getLimit();

        $sensor = $device->getSensorByType($sensorType);

        if ( ! $sensor) {
            return $this->envelope($device, $range, [], 0, false, $limit, [
                'source'            => 'positions',
                'sensor_configured' => false,
                'sensor'            => null,
            ]);
        }

        $sensorMeta = [
            'id'   => (int) $sensor->id,
            'type' => $sensor->type,
            'name' => $sensor->formatName(),
        ];

        $positions = $this->getPositions($device, $range, $limit);

        $alerts = [];

        foreach ($positions as $position) {
            $value = $this->getSensorValue($position, $sensor->id);

            if ( ! $this->isTriggered($value))
                continue;

            if ($this->isEmptyPoint($position->latitude, $position->longitude))
                continue;

            $alerts[] = $this->formatPosition($position, (float) $device->getSpeed($position), [
                'value'  => $value,
                'sensor' => $sensorMeta,
                'source' => 'position',
            ]);
        }

        return $this->envelope($device, $range, $alerts, count($alerts), $positions->count() >= $limit, $limit, [
            'source'            => 'positions',
            'sensor_configured' => true,
            'sensor'            => $sensorMeta,
        ]);
    }

    private function getOverspeedEvents(Device $device, array $range, $limit)
    {
        return Event::userAccessible($this->user)
            ->where('events.device_id', $device->id)
            ->where('events.type', Event::TYPE_OVERSPEED)
            ->where('events.time', '>=', $range['from'])
            ->where('events.time', '<=', $range['to'])
            ->orderBy('events.time', 'asc')
            ->orderBy('events.id', 'asc')
            ->limit($limit + 1)
            ->get();
    }

    private function getPositions(Device $device, array $range, $limit)
    {
        return $device->positions()
            ->where('time', '>=', $range['from'])
            ->where('time', '<=', $range['to'])
            ->orderBy('time', 'asc')
            ->orderBy('id', 'asc')
            ->limit($limit)
            ->get(self::POSITION_COLUMNS);
    }

    private function formatEvent(Event $event)
    {
        $threshold = $event->getAdditional('overspeed_speed');

        return [
            'id'        => (int) $event->id,
            'time'      => Formatter::time()->human($event->time),
            'raw_time'  => Formatter::time()->convert($event->time),
            'timestamp' => strtotime($event->time),
            'lat'       => is_null($event->latitude) ? null : (float) $event->latitude,
            'lng'       => is_null($event->longitude) ? null : (float) $event->longitude,
            'speed'     => (int) Formatter::speed()->format($event->speed),
            'altitude'  => is_null($event->altitude) ? null : (float) $event->altitude,
            'threshold' => is_null($threshold) ? null : (int) Formatter::speed()->format($threshold),
            'message'   => $event->message,
            'source'    => 'event',
        ];
    }

    private function formatPosition($position, $speed, array $extra)
    {
        return array_merge([
            'id'        => (int) $position->id,
            'time'      => Formatter::time()->human($position->time),
            'raw_time'  => Formatter::time()->convert($position->time),
            'timestamp' => strtotime($position->time),
            'lat'       => is_null($position->latitude) ? null : (float) $position->latitude,
            'lng'       => is_null($position->longitude) ? null : (float) $position->longitude,
            'speed'     => (int) Formatter::speed()->format($speed),
            'altitude'  => is_null($position->altitude) ? null : (float) $position->altitude,
        ], $extra);
    }

    private function envelope(Device $device, array $range, array $alerts, $total, $truncated, $limit, array $extra = [])
    {
        $count  = count($alerts);
        $first  = $count ? $alerts[0]['timestamp'] : null;
        $last   = $count ? $alerts[$count - 1]['timestamp'] : null;
        $bounds = ['min_lat' => null, 'max_lat' => null, 'min_lng' => null, 'max_lng' => null];

        foreach ($alerts as $alert) {
            if (is_null($alert['lat']) || is_null($alert['lng']))
                continue;

            $bounds['min_lat'] = is_null($bounds['min_lat']) ? $alert['lat'] : min($bounds['min_lat'], $alert['lat']);
            $bounds['max_lat'] = is_null($bounds['max_lat']) ? $alert['lat'] : max($bounds['max_lat'], $alert['lat']);
            $bounds['min_lng'] = is_null($bounds['min_lng']) ? $alert['lng'] : min($bounds['min_lng'], $alert['lng']);
            $bounds['max_lng'] = is_null($bounds['max_lng']) ? $alert['lng'] : max($bounds['max_lng'], $alert['lng']);
        }

        return array_merge([
            'device' => [
                'id'   => (int) $device->id,
                'name' => $device->name,
                'imei' => $device->imei,
            ],
            'range'   => [
                'from' => Formatter::time()->human($range['from']),
                'to'   => Formatter::time()->human($range['to']),
            ],
            'count'     => $count,
            'total'     => (int) $total,
            'truncated' => (bool) $truncated,
            'limit'     => $limit,
            'duration'  => ($first !== null && $last !== null) ? ($last - $first) : 0,
            'bounds'    => $bounds,
            'alerts'    => $alerts,
        ], $extra);
    }

    private function getDevice()
    {
        /** @var Device $device */
        $device = DeviceRepo::find($this->data['device_id']);

        $this->checkException('devices', 'own', $device);

        if ($device->isExpired())
            throw new ValidationException(['id' => trans('front.expired')]);

        return $device;
    }

    private function getRange()
    {
        $from = Formatter::time()->reverse($this->data['from_date'] . ' ' . $this->data['from_time']);
        $to   = Formatter::time()->reverse($this->data['to_date'] . ' ' . $this->data['to_time']);

        if (strtotime($from) > strtotime($to))
            throw new ValidationException(['id' => 'The "to" date/time must be later than the "from" date/time.']);

        return ['from' => $from, 'to' => $to];
    }

    private function getLimit()
    {
        $limit = (int) Arr::get($this->data, 'limit', self::DEFAULT_LIMIT);

        return max(1, min($limit, self::MAX_LIMIT));
    }

    /**
     * Reads a single sensor value out of positions.sensors_values.
     *
     * @param mixed $position
     * @param int   $sensorId
     * @return mixed
     */
    private function getSensorValue($position, $sensorId)
    {
        $values = $position->sensors_values ?? null;

        if (empty($values))
            return null;

        $values = is_string($values) ? json_decode($values, true) : $values;

        if (is_string($values))
            $values = json_decode($values, true);

        if ( ! is_array($values))
            return null;

        foreach ($values as $value) {
            if ( ! is_array($value) || ! array_key_exists('id', $value))
                continue;

            if ((int) $value['id'] != (int) $sensorId)
                continue;

            $saved = $value['val'] ?? null;

            return ($saved === '-') ? null : $saved;
        }

        return null;
    }

    private function isTriggered($value)
    {
        if (is_null($value) || $value === false || $value === '')
            return false;

        if (is_string($value)) {
            $value = strtolower(trim($value));

            return ! in_array($value, ['', '-', '0', '0.0', 'false', 'no', 'off', 'null'], true);
        }

        return (bool) $value;
    }

    private function isEmptyPoint($lat, $lng)
    {
        if (is_null($lat) || is_null($lng) || $lat === '' || $lng === '')
            return true;

        return ((float) $lat == 0 && (float) $lng == 0);
    }
}
