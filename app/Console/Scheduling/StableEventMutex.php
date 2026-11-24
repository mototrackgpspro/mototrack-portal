<?php

namespace App\Console\Scheduling;

use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Console\Scheduling\Event;

/**
 * MotoTrack: "without overlapping" lock, shared by all servers that use the same Redis cache.
 * Same as Laravel's CacheEventMutex, only with a lock name that does not depend on the PHP path.
 */
class StableEventMutex extends CacheEventMutex
{
    public function create(Event $event)
    {
        return $this->cache->store($this->store)->add(
            StableMutexName::of($event), true, $event->expiresAt * 60
        );
    }

    public function exists(Event $event)
    {
        return $this->cache->store($this->store)->has(StableMutexName::of($event));
    }

    public function forget(Event $event)
    {
        $this->cache->store($this->store)->forget(StableMutexName::of($event));
    }
}
