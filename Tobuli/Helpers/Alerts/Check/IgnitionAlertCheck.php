<?php

namespace Tobuli\Helpers\Alerts\Check;


use Tobuli\Entities\DeviceSensor;
use Tobuli\Entities\Event;

class IgnitionAlertCheck extends AlertCheck
{
    /**
     * Minimum seconds between two ignition notifications for the same alert + device.
     * Some trackers send several packets for the same moment with different ignition values
     * (status / heartbeat packets), which made the alert flip ON/OFF/ON repeatedly.
     */
    const MIN_INTERVAL = 60;

    /**
     * Last notified ignition state per "alertId:deviceId" => ['state' => bool, 'time' => int]
     * (kept in memory, restored from the events table after a restart)
     */
    protected static $lastNotified = [];

    /**
     * "alertId:deviceId" => true when a real change was held back by MIN_INTERVAL
     * and must still be sent with a later packet
     */
    protected static $pending = [];

    /**
     * @var DeviceSensor
     */
    protected $sensor;

    public function checkEvents($position, $prevPosition)
    {
        $this->sensor = $this->device->getEngineSensor();

        if (is_null($this->sensor))
            return null;

        $currentStatus = $this->check($position);

        switch ((int)$this->alert->state) {
            // only ON
            case 1:
                if ($currentStatus !== true) return null;
                break;
            // only OFF
            case 2:
                if ($currentStatus !== false) return null;
                break;
        }

        $previousStatus = $this->check($prevPosition);
        $offline_timeout = settings('main_settings.default_object_online_timeout') * 60;

        if (is_null($previousStatus)) {
            $previousStatus = $this->device->traccar->engine_on_at > $this->device->traccar->engine_off_at;
        }

        //device was offline, prev engine status unknown
        if ($prevPosition && (strtotime($position->time) - strtotime($prevPosition->time) > $offline_timeout))
            $previousStatus = null;

        if (is_null($currentStatus))
            return null;

        if ($currentStatus == $previousStatus) {
            // a change that was held back by MIN_INTERVAL is sent with this packet
            if ( ! isset(static::$pending[$this->cacheKey()]))
                return null;
        }

        // notify each real change once: ON -> OFF -> ON, no repeats / flapping
        if ( ! $this->passesRepeatGuard($currentStatus, $position))
            return null;

        $event = $this->getEvent();

        $event->type = $currentStatus ? Event::TYPE_IGNITION_ON : Event::TYPE_IGNITION_OFF;
        $event->message = '';

        return [$event];
    }

    protected function check($position)
    {
        if ( ! $position)
            return false;

        if ( ! $this->checkAlertPosition($position))
            return false;

        return $this->getEngineStatus($position);
    }

    protected function getEngineStatus($position) {
        $status = $this->sensor->getValuePosition($position);

        if (is_null($status))
            return null;

        if  ($status)
            return true;

        return false;
    }

    /**
     * Skip the notification when
     *  - the same state was already notified last time (ON after ON / OFF after OFF), or
     *  - the previous notification was less than MIN_INTERVAL seconds ago (flapping packets).
     * A real change that is skipped because of the interval is still sent with the next packet.
     */
    protected function passesRepeatGuard(bool $currentStatus, $position): bool
    {
        $time = strtotime($this->resolveEventTime($position));

        if ( ! $time)
            return true;

        $last = $this->getLastNotified();

        $key = $this->cacheKey();

        if ($last) {
            // "both" alert: never repeat the same state
            $bothStates = ! in_array((int)$this->alert->state, [1, 2], true);

            if ($bothStates && $last['state'] === $currentStatus) {
                unset(static::$pending[$key]);
                return false;
            }

            if (abs($time - $last['time']) < self::MIN_INTERVAL) {
                if ($bothStates)
                    static::$pending[$key] = true;

                return false;
            }
        }

        unset(static::$pending[$key]);

        static::$lastNotified[$key] = [
            'state' => $currentStatus,
            'time'  => $time,
        ];

        return true;
    }

    protected function getLastNotified(): ?array
    {
        $key = $this->cacheKey();

        if (array_key_exists($key, static::$lastNotified))
            return static::$lastNotified[$key];

        $last = null;

        try {
            $event = Event::where('alert_id', $this->alert->id)
                ->where('device_id', $this->device->id)
                ->whereIn('type', [Event::TYPE_IGNITION_ON, Event::TYPE_IGNITION_OFF])
                ->orderBy('id', 'desc')
                ->first(['type', 'time']);

            if ($event && $event->time) {
                $last = [
                    'state' => $event->type === Event::TYPE_IGNITION_ON,
                    'time'  => strtotime($event->time),
                ];
            }
        } catch (\Throwable $e) {
            $last = null;
        }

        return static::$lastNotified[$key] = $last;
    }

    protected function cacheKey(): string
    {
        return $this->alert->id . ':' . $this->device->id;
    }

}
