<?php

namespace App\Console\Scheduling;

use DateTimeInterface;
use Illuminate\Console\Scheduling\CacheSchedulingMutex;
use Illuminate\Console\Scheduling\Event;

/**
 * MotoTrack: "on one server" lock. When two servers run the scheduler, only the first one to take
 * this lock runs the job for that minute; the other one skips it.
 * Same as Laravel's CacheSchedulingMutex, only with a lock name that does not depend on the PHP path.
 */
class StableSchedulingMutex extends CacheSchedulingMutex
{
    public function create(Event $event, DateTimeInterface $time)
    {
        return $this->cache->store($this->store)->add(
            StableMutexName::of($event) . $time->format('Hi'), true, 3600
        );
    }

    public function exists(Event $event, DateTimeInterface $time)
    {
        return $this->cache->store($this->store)->has(
            StableMutexName::of($event) . $time->format('Hi')
        );
    }
}
