<?php namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Tobuli\Entities\TraccarDevice;

/**
 * MotoTrack: deletes GPS position (history) data older than N days (default 180) from every device's positions table.
 * Only positions are deleted: devices, events, alerts, reports and users are not touched.
 *
 * Scheduled daily in App\Console\Kernel. By hand:
 *   php artisan positions:clean --dry-run     (only counts what would be deleted)
 *   php artisan positions:clean               (deletes positions older than 180 days)
 *   php artisan positions:clean --days=365
 *
 * Rows are deleted in small batches with a short pause, so the position writer (insert:run) is never blocked for long.
 * A device whose table fails (missing table, ...) is logged and skipped; the others continue.
 */
class CleanOldPositionsCommand extends Command
{
    protected $signature = 'positions:clean
        {--days=180 : Keep this many days of positions; older ones are deleted}
        {--batch=5000 : Rows deleted per query}
        {--dry-run : Only count, delete nothing}';

    protected $description = 'MotoTrack: delete GPS positions older than N days (default 180)';

    /** safety net: never delete history newer than this, even if a smaller --days is given by mistake */
    const MIN_DAYS = 30;

    public function handle()
    {
        $days  = (int) $this->option('days');
        $batch = max(100, (int) $this->option('batch'));
        $dry   = (bool) $this->option('dry-run');

        if ($days < self::MIN_DAYS) {
            $this->error("--days must be at least " . self::MIN_DAYS . " (got {$days}). Nothing deleted.");
            return 1;
        }

        // positions.time is stored in Bangladesh time
        $cutoff = Carbon::now('Asia/Dhaka')->subDays($days)->startOfDay()->format('Y-m-d H:i:s');

        $this->line(($dry ? '[DRY RUN] ' : '') . "Deleting positions older than {$cutoff} ({$days} days)");

        $all = TraccarDevice::count();
        $i = 0;
        $total = 0;
        $failed = 0;

        TraccarDevice::orderBy('id')->chunk(500, function ($devices) use ($cutoff, $batch, $dry, $all, &$i, &$total, &$failed) {
            foreach ($devices as $device) {
                $i++;

                try {
                    $query = $device->positions()->where('time', '<', $cutoff);

                    if ($dry) {
                        $count = (clone $query)->count();
                    } else {
                        $count = 0;
                        do {
                            $deleted = (clone $query)->limit($batch)->delete();
                            $count += $deleted;

                            if ($deleted > 0) {
                                usleep(100000);   // 0.1 s pause between batches
                            }
                        } while ($deleted >= $batch);
                    }

                    $total += $count;

                    if ($count > 0) {
                        $this->line("({$i}/{$all}) device {$device->id}: {$count}");
                    }
                } catch (\Throwable $e) {
                    $failed++;
                    $this->error("({$i}/{$all}) device {$device->id}: " . $e->getMessage());
                }
            }
        });

        $this->line(($dry ? '[DRY RUN] would delete ' : 'Deleted ') . "{$total} positions from {$all} devices"
            . ($failed ? ", {$failed} devices failed" : '') . '.');

        return 0;
    }
}
