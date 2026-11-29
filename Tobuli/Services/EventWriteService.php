<?php

namespace Tobuli\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Event;
use Tobuli\Entities\SendQueue;

class EventWriteService
{
    /** MotoTrack: channels that reach the customer. Tracker commands and webhooks are not notifications. */
    private const CUSTOMER_CHANNELS = ['push', 'email', 'sms', 'sharing_email', 'sharing_sms', 'popup', 'sound'];

    /**
     * MotoTrack: true when this moment is too long ago to notify the customer about it now.
     * $allowance (seconds) is a delay that is intended, for example an alert that waits to be confirmed.
     */
    public static function isLate($time, int $allowance = 0): bool
    {
        $maxMinutes = (int) config('tobuli.alert_max_delay_minutes', 15);
        $stamp = $time ? strtotime((string) $time) : false;

        if ($maxMinutes <= 0 || !$stamp) {
            return false;
        }

        return time() - $stamp > $maxMinutes * 60 + $allowance;
    }

    /**
     * MotoTrack: a tracker that was out of network sends its stored data later, and the alerts in it are old.
     * They are still saved (alert report, history) but silent: no push / SMS / email / popup, and not in the
     * app's notification list.
     */
    public function muteLate($events, int $allowance = 0): void
    {
        foreach ((array) $events as $event) {
            if (!$event || !self::isLate($event->time, $allowance)) {
                continue;
            }

            $event->silent = true;

            $channels = is_array($event->channels)
                ? array_diff_key($event->channels, array_flip(self::CUSTOMER_CHANNELS))
                : [];

            $event->channels = $channels ?: null;
        }
    }

    /**
     * @param $events array
     */
    public function write($events)
    {
        if (empty($events))
            return;

        $this->writeEvents($events);
        $this->writeSendQueue($events);
        $this->writeEventFireAt($events);
    }

    protected function writeEvents($events)
    {
        $events = Arr::where($events, function($event, $key) {
            return !empty($event);
        });

        if (empty($events))
            return;

        $now = \Carbon::now();
        
        /** @var Event $event */
        foreach ($events as $event) {
            if (!$event->created_at) {
                $event->setCreatedAt($now);
            }

            if (!$event->updated_at) {
                $event->setUpdatedAt($now);
            }
        }

        $data = array_map(fn (Event $event) => $event->toArrayMassInsert(), $events);
        Event::insert($data);
    }

    protected function writeEventFireAt($events)
    {
        $events = Arr::where($events, function($event) {
            return $event->device_id && $event->alert_id;
        });

        if (empty($events))
            return;

        foreach ($events as $event) {
            DB::table('alert_device')
                ->where('alert_id',  $event->alert_id)
                ->where('device_id',  $event->device_id)
                ->update([
                    'fired_at' => $event->time
                ]);
        }
    }

    protected function writeSendQueue($events)
    {
        if (empty($events))
            return;

        SendQueue::insert(array_map(function(Event $event) {
            return (new SendQueue([
                'user_id'   => $event->user_id,
                'type'      => $event->type,
                'data'      => $event,
                'channels'  => $event->channels,
                'sender'    => $event->sender ?? null,
            ]))->toArrayMassInsert();
            }, $events));
    }
}
