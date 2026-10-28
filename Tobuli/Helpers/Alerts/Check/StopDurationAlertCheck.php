<?php

namespace Tobuli\Helpers\Alerts\Check;


use Tobuli\Entities\Event;

class StopDurationAlertCheck extends AlertCheck
{
    /** MotoTrack: no stop notification for stops shorter than this (minutes) */
    const MIN_STOP_MINUTES = 30;

    public function checkEvents($position, $prevPosition)
    {
        if ( ! $this->check())
            return null;

        $event = $this->getEvent();

        $event->type = Event::TYPE_STOP_DURATION;
        $event->message = '';
        $event->setAdditional('stop_duration', round($this->device->getStopDuration() / 60));
        $event->setAdditional('moved_at', $this->device->moved_at);

        // MotoTrack: when the stop started - the last ignition OFF (if the ignition is off now and went off
        // after the vehicle stopped moving), otherwise the moment it stopped moving.
        // The message then shows the exact stop time: "Stopped for 1 h 25 min (ignition off since 11:44 AM)".
        $traccar = $this->device->traccar;
        $movedAt = $traccar->moved_at ?? null;
        $offAt   = $traccar->engine_off_at ?? null;
        $onAt    = $traccar->engine_on_at ?? null;
        $valid   = function ($t) { return $t && strtotime($t) > 946684800; }; // after 2000-01-01

        $ignitionOff = $valid($offAt) && (! $valid($onAt) || strtotime($offAt) >= strtotime($onAt));

        if ($ignitionOff && (! $valid($movedAt) || strtotime($offAt) >= strtotime($movedAt) - 3600)) {
            $event->setAdditional('stop_since', $offAt);
            $event->setAdditional('stop_since_type', 'ignition_off');
        } elseif ($valid($movedAt)) {
            $event->setAdditional('stop_since', $movedAt);
            $event->setAdditional('stop_since_type', 'stopped');
        }

        $this->silent($event);

        return [$event];
    }

    public function check()
    {
        if ( $this->alert->stop_duration < 1 )
            return false;

        $stopDuration = $this->device->getStopDuration();

        if (is_null($stopDuration))
            return false;

        $stopDuration = round($stopDuration / 60);

        // MotoTrack: "Stopped for" is only sent after at least 30 minutes, even if the alert is set lower
        if ($stopDuration < max((int) $this->alert->stop_duration, self::MIN_STOP_MINUTES))
            return false;

        $moved_at = $this->device->traccar->moved_at;

        if ( ! $moved_at )
            return false;

        // MotoTrack: an empty / 1970 "moved at" gave messages like "29875287 minutes"
        if (strtotime($moved_at) < 946684800)
            return false;

        if ( ! $this->checkOccurred($moved_at))
            return false;

        $position = $this->getPosition();

        if ( ! $position)
            return false;

        if ( ! $this->checkAlertPosition($position))
            return false;

        return true;
    }
}