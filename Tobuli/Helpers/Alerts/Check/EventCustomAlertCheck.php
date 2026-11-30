<?php

namespace Tobuli\Helpers\Alerts\Check;

use Tobuli\Entities\Event;
use Tobuli\Services\ConditionService;

class EventCustomAlertCheck extends AlertCheck
{
    /**
     * Accident / vibration alarms: trackers repeat them many times.
     * Only ONE notification per alert + device within this many seconds.
     */
    const ACCIDENT_REPEAT_WINDOW = 1800; // 30 minutes

    /**
     * Alarms limited to one notification per ACCIDENT_REPEAT_WINDOW:
     *  - alarm = accident / vibration
     *  - vibration = 1 (separate "vibration" parameter)
     */
    const REPEAT_LIMITED_ALARMS = ['accident', 'vibration'];

    /**
     * "alertId:deviceId" => unix time of the last accident notification (memory, restored from events table)
     */
    protected static $lastAccident = [];

    public function checkEvents($position, $prevPosition)
    {
        if ( ! $this->checkAlertPosition($position)) {
            if ($this->hasContinuousDuration()) {
                $this->resetStartedAt();
            }

            return null;
        }

        $events = [];

        foreach ($this->alert->events_custom as $eventCustom)
        {
            // MotoTrack: only the tracker's own powerCut alarm counts as a power cut
            if ($this->isPowerCutGuess($eventCustom))
                continue;

            $currentStatus = $this->check($position, $eventCustom);

            if ($this->hasContinuousDuration()) {
                if ( ! is_null($currentStatus))
                    $currentStatus ? $this->setStartedAt($position->time) : $this->resetStartedAt();

                if ( ! $currentStatus)
                    continue;

                if ( ! $this->checkContinuousDuration($position))
                    continue;

                if (!$eventCustom->always && $this->checkContinuousDuration($prevPosition))
                    continue;

            } else {
                if ( ! $currentStatus)
                    continue;

                if (!$eventCustom->always && $this->getFiredAt() && $this->check($prevPosition, $eventCustom))
                    continue;
            }

            // accident / vibration alarm: one notification only, repeats are ignored
            if ($this->isAccidentEvent($eventCustom) && $this->isRepeatedAccident($eventCustom, $position))
                continue;

            $event = $this->getEvent();

            $event->type = Event::TYPE_CUSTOM;
            $event->message = $eventCustom->message;

            $this->silent($event);

            $events[] = $event;
        }

        return $events;
    }

    /**
     * MotoTrack: a rule made only of "power = 0", "charge = false" and / or "charging = 0" ("External Power
     * Disconnected", "Vehicle Power Disconnected", "Main Battery Disconnected"). These values can be momentary or
     * carried over from an older position, so such a rule creates no alert at all: no push, SMS, email, popup or call. "alarm = powerCut" is not affected.
     */
    protected function isPowerCutGuess($eventCustom): bool
    {
        if (empty($eventCustom->conditions) || ! is_array($eventCustom->conditions))
            return false;

        foreach ($eventCustom->conditions as $condition) {
            $tag = strtolower(trim($condition['tag'] ?? ''));
            $value = strtolower(trim((string) ($condition['tag_value'] ?? '')));

            $powerZero = $tag === 'power' && is_numeric($value) && (float) $value == 0;
            $chargeOff = in_array($tag, ['charge', 'charging'], true) && in_array($value, ['false', '0'], true);

            if (($condition['type'] ?? null) != ConditionService::TYPE_EQUAL || (! $powerZero && ! $chargeOff))
                return false;
        }

        return true;
    }

    protected function check($position, $eventCustom)
    {
        if ( ! $position)
            return null;

        if ($eventCustom->protocol != '*' && $eventCustom->protocol != $position->protocol)
            return null;

        if ( ! $this->checkCustomEventConditions($position, $eventCustom))
            return false;

        return true;
    }

    protected function checkCustomEventConditions($position, $customEvent)
    {
        $parameters = $position->parameters;
        $parameters['speed'] = $this->device->getSpeed($position);

        if (empty($customEvent->conditions))
            return false;

        foreach ($customEvent->conditions as $condition)
        {
            if (!array_key_exists($condition['tag'], $parameters)) {
                $value = null;
            } else {
                $value = $parameters[$condition['tag']];

                if ($condition['tag'] == 'rfid' && $position->protocol == 'meitrack')
                    $value = hexdec($value);

                preg_match('/\%SETFLAG\[([0-9]+)\,([0-9]+)\,([\s\S]+)\]\%/', $condition['tag_value'], $match);
                if (isset($match['1']) && isset($match['2']) && isset($match['3'])) {
                    $condition['tag_value'] = $match['3'];
                    $value = substr($value, $match['1'], $match['2']);
                }
            }

            if ( ! ConditionService::check($condition['type'], $value, $condition['tag_value'])) {
                return false;
            }
        }

        return true;
    }


    protected function checkContinuousDuration($position)
    {
        if (empty($position))
            return null;

        if (empty($this->alert->pivot->started_at))
            return false;

        $duration = strtotime($position->time) - strtotime($this->alert->pivot->started_at);

        return $this->alert->continuous_duration < $duration;
    }

    protected function hasContinuousDuration()
    {
        return $this->alert->continuous_duration > 0 ? true : false;
    }

    protected function getFiredAt()
    {
        return $this->alert->pivot->fired_at ?? null;
    }

    protected function setStartedAt($time)
    {
        if (!is_null($this->alert->pivot->started_at))
            return;

        $this->saveStartedAt($time);
    }

    protected function resetStartedAt()
    {
        if (is_null($this->alert->pivot->started_at))
            return;

        $this->saveStartedAt(null);
    }

    protected function saveStartedAt($time)
    {
        $this->alert->pivot->started_at = $time;

        $this->alert->devices()->updateExistingPivot($this->device->id, [
            'started_at' => $time
        ]);
    }

    /**
     * Custom event that checks an accident or vibration alarm
     * (alarm = accident / alarm = vibration / vibration parameter).
     */
    protected function isAccidentEvent($eventCustom): bool
    {
        if (empty($eventCustom->conditions) || ! is_array($eventCustom->conditions))
            return false;

        foreach ($eventCustom->conditions as $condition) {
            $tag = strtolower(trim($condition['tag'] ?? ''));
            $value = strtolower(trim((string) ($condition['tag_value'] ?? '')));

            if ($tag === 'alarm' && in_array($value, self::REPEAT_LIMITED_ALARMS, true))
                return true;

            if ($tag === 'vibration')
                return true;
        }

        return false;
    }

    /**
     * true when an accident notification for this alert + device was already created
     * within ACCIDENT_REPEAT_WINDOW; otherwise remembers this one and returns false.
     */
    protected function isRepeatedAccident($eventCustom, $position): bool
    {
        $time = strtotime($position->time);

        if ( ! $time)
            return false;

        $key = $this->alert->id . ':' . $this->device->id;

        if ( ! array_key_exists($key, static::$lastAccident)) {
            $last = null;

            try {
                $lastTime = Event::where('alert_id', $this->alert->id)
                    ->where('device_id', $this->device->id)
                    ->where('type', Event::TYPE_CUSTOM)
                    ->orderBy('id', 'desc')
                    ->value('time');

                if ($lastTime)
                    $last = strtotime($lastTime);
            } catch (\Throwable $e) {
                $last = null;
            }

            static::$lastAccident[$key] = $last;
        }

        $last = static::$lastAccident[$key];

        if ($last && abs($time - $last) < self::ACCIDENT_REPEAT_WINDOW)
            return true;

        static::$lastAccident[$key] = $time;

        return false;
    }
}
