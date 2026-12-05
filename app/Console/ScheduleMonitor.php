<?php

namespace App\Console;

use Cron\CronExpression;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: records every run of every job in app/Console/Kernel.php (start, end, duration, exit code, the end of
 * its output when it fails, and when it was skipped) so the admin page "Server Status" can show which job ran when,
 * which failed and why.
 *
 * Attached once at the end of Kernel::schedule(). It only listens: it never changes when or how a job runs, and any
 * error in here is swallowed, so monitoring can never stop a job. Times are Bangladesh time, like the rest of the DB.
 */
class ScheduleMonitor
{
    const RUNS = 'schedule_task_runs';
    const TASKS = 'schedule_tasks';

    /** history kept (days) */
    const KEEP_DAYS = 7;

    /** characters of output kept per run */
    const OUTPUT_KEEP = 3000;

    /** a job counts as missed when it has not started this long after it was due (seconds) */
    const GRACE = 120;

    private static bool $listening = false;
    private static ?bool $ready = null;

    // ------------------------------------------------------------------ recording

    public static function attach(Schedule $schedule): void
    {
        foreach ($schedule->events() as $event) {
            self::watch($event);
        }

        if (!self::$listening) {
            self::$listening = true;

            Events::listen(ScheduledTaskSkipped::class, function (ScheduledTaskSkipped $skipped) {
                self::skipped($skipped->task);
            });
        }
    }

    /**
     * Short stable id of a job (same expression + command = same job). Built from the label, not the full command:
     * the command starts with the PHP binary, which is "php" for the scheduler but "php-fpm" for the web page.
     */
    public static function key(ScheduledEvent $event): string
    {
        return substr(sha1($event->expression . '|' . self::label($event)), 0, 16);
    }

    /** "queue:work redis --queue=send ..." instead of "'/usr/bin/php8.5' 'artisan' queue:work ..." */
    public static function label(ScheduledEvent $event): string
    {
        if (is_string($event->description) && $event->description !== '') {
            return $event->description;
        }

        $command = (string) $event->command;

        if (preg_match("/'?artisan'?\s+(.+)$/", $command, $m)) {
            return trim($m[1]);
        }

        return $command;
    }

    private static function watch(ScheduledEvent $event): void
    {
        // Foreground jobs: keep their output in a file (overwritten each run) so a failure can show why.
        // Background jobs keep /dev/null: queue:work runs for hours and would fill the disk.
        try {
            if (!$event->runInBackground && $event->command && $event->output === $event->getDefaultOutput()) {
                $dir = storage_path('logs/schedule');

                if (is_dir($dir) || @mkdir($dir, 0775, true)) {
                    $event->sendOutputTo($dir . '/' . self::key($event) . '.log');
                }
            }
        } catch (\Throwable $e) {
            // keep the job as it was
        }

        $event->before(function () use ($event) {
            self::started($event);
        });

        // for background jobs this runs in "schedule:finish" when the job has really ended, with its exit code
        $event->then(function () use ($event) {
            self::finished($event);
        });
    }

    private static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::hasTable(self::RUNS) && Schema::hasTable(self::TASKS);
            } catch (\Throwable $e) {
                self::$ready = false;
            }
        }

        return self::$ready;
    }

    private static function started(ScheduledEvent $event): void
    {
        if (!self::ready()) {
            return;
        }

        try {
            $key = self::key($event);
            $now = date('Y-m-d H:i:s');

            // an earlier run that never reported its end (the process was killed, e.g. by a supervisor restart)
            DB::table(self::RUNS)
                ->where('task', $key)
                ->where('status', 'running')
                ->update(['status' => 'unknown', 'finished_at' => $now]);

            DB::table(self::RUNS)->insert([
                'task'       => $key,
                'command'    => mb_substr(self::label($event), 0, 255),
                'background' => $event->runInBackground ? 1 : 0,
                'status'     => 'running',
                'started_at' => $now,
            ]);

            if (mt_rand(1, 200) === 1) {
                DB::table(self::RUNS)
                    ->where('started_at', '<', date('Y-m-d H:i:s', strtotime('-' . self::KEEP_DAYS . ' days')))
                    ->delete();
            }
        } catch (\Throwable $e) {
            // monitoring must never stop a job
        }
    }

    private static function finished(ScheduledEvent $event): void
    {
        if (!self::ready()) {
            return;
        }

        try {
            $key = self::key($event);
            $now = date('Y-m-d H:i:s');
            $code = $event->exitCode;
            $status = ($code === null || (int) $code === 0) ? 'success' : 'failed';

            $run = DB::table(self::RUNS)
                ->where('task', $key)
                ->where('status', 'running')
                ->orderBy('id', 'desc')
                ->first();

            $data = [
                'status'       => $status,
                'exit_code'    => $code === null ? null : (int) $code,
                'finished_at'  => $now,
                'duration_sec' => $run ? max(0, time() - strtotime($run->started_at)) : null,
                'output'       => self::outputTail($event),
            ];

            if ($run) {
                DB::table(self::RUNS)->where('id', $run->id)->update($data);
            } else {
                DB::table(self::RUNS)->insert($data + [
                    'task'       => $key,
                    'command'    => mb_substr(self::label($event), 0, 255),
                    'background' => $event->runInBackground ? 1 : 0,
                    'started_at' => $now,
                ]);
            }
        } catch (\Throwable $e) {
            // monitoring must never stop a job
        }
    }

    private static function skipped(ScheduledEvent $event): void
    {
        if (!self::ready()) {
            return;
        }

        try {
            // busy = the previous run still holds the "without overlapping" lock; else a when() / skip() condition
            $busy = $event->withoutOverlapping && $event->mutex->exists($event);

            DB::table(self::TASKS)->updateOrInsert(
                ['task' => self::key($event)],
                [
                    'command'         => mb_substr(self::label($event), 0, 255),
                    'last_skipped_at' => date('Y-m-d H:i:s'),
                    'skip_reason'     => $busy ? 'busy' : 'condition',
                ]
            );
        } catch (\Throwable $e) {
            // monitoring must never stop a job
        }
    }

    private static function outputTail(ScheduledEvent $event): ?string
    {
        $file = $event->output;

        if ($event->runInBackground || !$file || $file === $event->getDefaultOutput() || !is_file($file)) {
            return null;
        }

        $size = (int) @filesize($file);
        $handle = @fopen($file, 'r');

        if (!$handle) {
            return null;
        }

        if ($size > self::OUTPUT_KEEP) {
            fseek($handle, -self::OUTPUT_KEEP, SEEK_END);
        }

        $text = (string) stream_get_contents($handle);
        fclose($handle);

        $text = trim(preg_replace('/\e\[[\d;]*m/', '', $text));

        return $text === '' ? null : $text;
    }

    // ------------------------------------------------------------------ report for the Server Status page

    public static function report(Schedule $schedule): array
    {
        if (!self::ready()) {
            return ['available' => false, 'tasks' => [], 'last_activity' => null];
        }

        $events = $schedule->events();
        $keys = array_map([self::class, 'key'], $events);

        // MotoTrack: the last 10 runs of every job in ONE query (was one query per job: slow on a server whose
        // database is far away, e.g. Node 3 after a write makes reads 'sticky' to Server 1)
        $recent = [];
        $latest = [];
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        foreach (!$keys ? [] : DB::select('SELECT * FROM (SELECT r.*, ROW_NUMBER() OVER (PARTITION BY task ORDER BY id DESC) AS rn FROM '
            . self::RUNS . ' r WHERE task IN (' . $placeholders . ')) x WHERE rn <= 10 ORDER BY id DESC', $keys) as $row) {
            $recent[$row->task][] = $row;
            if ((int) $row->rn === 1) {
                $latest[$row->task] = $row;
            }
        }

        $since = date('Y-m-d H:i:s', strtotime('-24 hours'));
        $counts = DB::table(self::RUNS)
            ->select('task', DB::raw('COUNT(*) AS runs'), DB::raw("SUM(status = 'failed') AS fails"))
            ->whereIn('task', $keys)
            ->where('started_at', '>=', $since)
            ->groupBy('task')
            ->get()->keyBy('task');

        $lastFailed = DB::table(self::RUNS)
            ->whereIn('id', function ($q) use ($keys) {
                $q->selectRaw('MAX(id)')->from(self::RUNS)->whereIn('task', $keys)->where('status', 'failed')->groupBy('task');
            })
            ->get()->keyBy('task');

        $skips = DB::table(self::TASKS)->whereIn('task', $keys)->get()->keyBy('task');
        $monitorSince = DB::table(self::RUNS)->whereIn('task', $keys)->min('started_at');
        // MotoTrack: "Scheduled jobs stopped" is checked on the MAIN database (Server 1), not on a server's local
        // MySQL copy: when the copy is behind (Node 3), the copy's newest run is old and the alert fired falsely.
        $lastActivity = DB::table(self::RUNS)->useWritePdo()->max('started_at');

        $tasks = [];

        foreach ($events as $event) {
            $key = self::key($event);
            $tz = $event->timezone ?: config('app.timezone');
            $last = $latest[$key] ?? null;
            $skip = $skips[$key] ?? null;
            $count = $counts[$key] ?? null;
            $failed = $lastFailed[$key] ?? null;

            try {
                $cron = new CronExpression($event->expression);
                $prevDue = $cron->getPreviousRunDate('now', 0, true, $tz)->getTimestamp();
                $nextDue = $cron->getNextRunDate('now', 0, false, $tz)->getTimestamp();
            } catch (\Throwable $e) {
                $prevDue = $nextDue = null;
            }

            list($state, $note) = self::state($last, $skip, $prevDue, $monitorSince);

            $tasks[] = [
                'key'          => $key,
                'command'      => self::label($event),
                'expression'   => $event->expression,
                'when'         => self::human($event->expression),
                'timezone'     => $tz,
                'background'   => (bool) $event->runInBackground,
                'no_overlap'   => (bool) $event->withoutOverlapping,
                'next_run'     => $nextDue ? date('Y-m-d H:i:s', $nextDue) : null,
                'state'        => $state,
                'note'         => $note,
                'last'         => $last ? self::run($last) : null,
                'runs_24h'     => $count ? (int) $count->runs : 0,
                'fails_24h'    => $count ? (int) $count->fails : 0,
                'last_failure' => $failed ? self::run($failed, true) : null,
                'last_skipped' => $skip->last_skipped_at ?? null,
                'skip_reason'  => $skip->skip_reason ?? null,
                'recent'       => array_map(function ($r) { return self::run($r); }, $recent[$key] ?? []),
            ];
        }

        // problems first, then by name
        $order = ['fail' => 0, 'warn' => 1, 'run' => 2, 'ok' => 3, 'idle' => 4];
        usort($tasks, function ($a, $b) use ($order) {
            return [$order[$a['state']] ?? 9, $a['command']] <=> [$order[$b['state']] ?? 9, $b['command']];
        });

        return [
            'available'     => true,
            'tasks'         => $tasks,
            'last_activity' => $lastActivity,
            'activity_age'  => $lastActivity ? max(0, time() - strtotime($lastActivity)) : null,
        ];
    }

    /** @return array [state ok|run|warn|fail|idle, note] */
    private static function state($last, $skip, ?int $prevDue, $monitorSince): array
    {
        if ($last && $last->status === 'failed') {
            return ['fail', 'Last run failed (exit code ' . $last->exit_code . ').'];
        }

        if ($last && $last->status === 'running') {
            return ['run', 'Running since ' . self::short($last->started_at) . '.'];
        }

        $lastStart = $last ? strtotime($last->started_at) : 0;
        $lastSkip = ($skip && $skip->last_skipped_at) ? strtotime($skip->last_skipped_at) : 0;

        if ($prevDue && $prevDue < time() - self::GRACE && max($lastStart, $lastSkip) < $prevDue - 30) {
            $monitorStart = $monitorSince ? strtotime($monitorSince) : null;

            if ($monitorStart && $monitorStart < $prevDue) {
                return ['warn', 'Was due at ' . self::short(date('Y-m-d H:i:s', $prevDue)) . ' but did not start. Is the scheduler running?'];
            }

            return ['idle', 'No run recorded yet.'];
        }

        if ($lastSkip > $lastStart) {
            return $skip->skip_reason === 'busy'
                ? ['run', 'The previous run is still working (skipped at ' . self::short($skip->last_skipped_at) . ').']
                : ['idle', 'Skipped at ' . self::short($skip->last_skipped_at) . ': nothing to do (its run condition was not met).'];
        }

        if ($last && $last->status === 'unknown') {
            return ['warn', 'The last run stopped without reporting an end (process killed or server restarted).'];
        }

        if (!$last) {
            return ['idle', 'No run recorded yet.'];
        }

        return ['ok', null];
    }

    private static function run($r, bool $withOutput = false): array
    {
        return [
            'started_at'   => $r->started_at,
            'finished_at'  => $r->finished_at,
            'duration_sec' => $r->duration_sec === null ? null : (int) $r->duration_sec,
            'status'       => $r->status,
            'exit_code'    => $r->exit_code === null ? null : (int) $r->exit_code,
            'output'       => $withOutput || $r->status === 'failed' ? $r->output : null,
        ];
    }

    private static function short(string $time): string
    {
        $ts = strtotime($time);

        return date(date('Y-m-d', $ts) === date('Y-m-d') ? 'h:i A' : 'd M h:i A', $ts);
    }

    /** Plain words for the common cron expressions; anything else is shown as it is. */
    public static function human(string $expression): string
    {
        $p = preg_split('/\s+/', trim($expression));

        if (count($p) !== 5) {
            return $expression;
        }

        list($min, $hour, $dom, $mon, $dow) = $p;
        $everyDay = $dom === '*' && $mon === '*' && $dow === '*';
        $at = function ($h, $m) {
            return date('h:i A', mktime((int) $h, (int) $m, 0));
        };

        if ($everyDay && $hour === '*') {
            if ($min === '*') {
                return 'Every minute';
            }
            if (preg_match('/^\*\/(\d+)$/', $min, $m)) {
                return 'Every ' . $m[1] . ' minutes';
            }
            if (ctype_digit($min)) {
                return $min === '0' ? 'Every hour (at :00)' : 'Every hour at :' . str_pad($min, 2, '0', STR_PAD_LEFT);
            }
        }

        if ($everyDay && ctype_digit($min) && preg_match('/^\d+(,\d+)*$/', $hour)) {
            $times = array_map(function ($h) use ($at, $min) { return $at($h, $min); }, explode(',', $hour));

            return 'Every day at ' . implode(', ', $times);
        }

        if ($everyDay && ctype_digit($min) && preg_match('/^\*\/(\d+)$/', $hour, $m)) {
            return 'Every ' . $m[1] . ' hours at :' . str_pad($min, 2, '0', STR_PAD_LEFT);
        }

        return $expression;
    }
}
