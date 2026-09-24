<?php

namespace Tobuli\Helpers\Alerts\Check;

use Tobuli\Entities\Event;

/**
 * Idle alert — fires ONCE per engine-on cycle:
 * the engine is on and the vehicle has been standing still for at least the alert's
 * "idle duration". After that it stays quiet until the engine is switched off and on again.
 *
 * (Previously it re-armed every time `moved_at` changed, so GPS drift while idling
 *  kept re-triggering the alert and flooded users with push notifications.)
 */
class IdleDurationAlertCheck extends AlertCheck
{
    public function checkEvents($position, $prevPosition)
    {
        if ( ! $this->check())
            return null;

        $event = $this->getEvent();

        $event->type = Event::TYPE_IDLE_DURATION;
        $event->message = '';

        $event->setAdditional('idle_duration', round($this->device->getIdleDuration() / 60));

        $this->silent($event);

        // remember in memory too, so the long-running position writer can't fire it twice
        // before the fired_at value is written to the database
        $this->rememberFiredAt($event->time);

        // remember which engine-on cycle was already notified (clock/timezone independent)
        $this->markCycleNotified();

        return [$event];
    }

    public function check()
    {
        if ( $this->alert->idle_duration < 1 )
            return false;

        if ($this->device->isOffline())
            return false;

        $position = $this->getPosition();

        if ( ! $position)
            return false;

        $traccar = $this->device->traccar;

        if ( ! $traccar)
            return false;

        $engineOnAt      = $this->toTime($traccar->engine_on_at ?? null);
        $engineOffAt     = $this->toTime($traccar->engine_off_at ?? null);
        $engineChangedAt = $this->toTime($traccar->engine_changed_at ?? null);

        // engine must be ON right now
        if ( ! $engineOnAt || $engineOnAt < $engineOffAt)
            return false;

        // moment the current engine-on cycle started
        $cycleStart = max($engineChangedAt, $engineOffAt);

        if ( ! $cycleStart)
            return false;

        $duration = round($this->device->getIdleDuration() / 60);

        if ($duration < $this->alert->idle_duration)
            return false;

        if ( ! $this->checkAlertPosition($position))
            return false;

        // only once per engine-on cycle.
        // Not compared by time: alerts:check stamps events with the server clock while engine
        // timestamps come from the device clock (timezones can differ), so the cycle's own
        // start value is stored and compared instead.
        $this->cycleKey = (string) ($traccar->engine_changed_at ?: $traccar->engine_off_at);

        if ($this->cycleAlreadyNotified())
            return false;

        return true;
    }

    /** @var string|null engine-on cycle currently being checked */
    protected $cycleKey = null;

    // The notified cycle is stored in alert_device.started_at (a column idle alerts don't otherwise use),
    // so it survives restarts and cache clears.
    protected function notifiedCycle()
    {
        $values = [];

        if ($this->alert->pivot ?? null)
            $values[] = $this->alert->pivot->started_at ?? null;

        if ($this->device->pivot ?? null)
            $values[] = $this->device->pivot->started_at ?? null;

        return max($values ?: [null]);
    }

    protected function cycleAlreadyNotified()
    {
        $notified = $this->notifiedCycle();

        return $notified && strtotime($notified) === strtotime($this->cycleKey);
    }

    protected function markCycleNotified()
    {
        if ($this->alert->pivot ?? null)
            $this->alert->pivot->started_at = $this->cycleKey;

        if ($this->device->pivot ?? null)
            $this->device->pivot->started_at = $this->cycleKey;

        try {
            $this->alert->devices()->updateExistingPivot($this->device->id, [
                'started_at' => $this->cycleKey
            ]);
        } catch (\Throwable $e) {}
    }

    protected function toTime($value)
    {
        if (empty($value) || $value === '0000-00-00 00:00:00')
            return 0;

        $time = strtotime($value);

        return $time ?: 0;
    }

    protected function rememberFiredAt($time)
    {
        if ($this->alert->pivot ?? null)
            $this->alert->pivot->fired_at = $time;

        if ($this->device->pivot ?? null)
            $this->device->pivot->fired_at = $time;
    }
}
