<?php

namespace App\Console\Scheduling;

use App\Console\ScheduleMonitor;
use Illuminate\Console\Scheduling\Event;

/**
 * MotoTrack: a job must get the same lock name on every server.
 *
 * Laravel builds the lock name from the full command line, and that starts with the PHP binary
 * ('/usr/bin/php8.5' on one server, another path on the next). Two servers would then hold
 * different locks for the same job, so "one server only" and "without overlapping" would not work
 * between servers. This name uses only the schedule and the artisan command, which are the same
 * everywhere.
 */
class StableMutexName
{
    public static function of(Event $event): string
    {
        $label = ScheduleMonitor::label($event);

        if ($label === '') {
            return $event->mutexName();
        }

        return 'framework' . DIRECTORY_SEPARATOR . 'schedule-' . sha1($event->expression . '|' . $label);
    }
}
