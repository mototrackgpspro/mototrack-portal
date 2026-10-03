<?php

namespace Cmsv6\Console;

use App\Console\PositionsStack;
use Cmsv6\Cmsv6Client;
use Cmsv6\DeviceDirectory;
use Cmsv6\PositionMapper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Polls CMSV6 for live positions and pushes them into MotoTrack's normal
 * positions queue, so map, history, alerts, reports and sockets work as usual.
 *
 * Scheduled every minute by Cmsv6ServiceProvider; each run loops for ~55 seconds.
 */
class SyncCommand extends Command
{
    protected $signature = 'cmsv6:sync {--once : Poll a single time and exit}';

    protected $description = 'Import live positions from CMSV6 into MotoTrack';

    public function handle(Cmsv6Client $client, DeviceDirectory $directory)
    {
        if (!config('cmsv6.enabled') || !config('cmsv6.sync.enabled')) {
            $this->line('CMSV6 sync disabled.');
            return 0;
        }

        $mapper   = new PositionMapper(config('cmsv6.sync'));
        $stack    = new PositionsStack();
        $interval = max(5, (int) config('cmsv6.sync.interval'));
        $until    = time() + 55;

        do {
            $started = time();

            try {
                $pushed = $this->pollOnce($client, $directory, $mapper, $stack);
                $this->line(date('H:i:s') . " pushed {$pushed} position(s)");
            } catch (\Throwable $e) {
                Log::error('[cmsv6] sync failed: ' . $e->getMessage());
                $this->error($e->getMessage());
            }

            if ($this->option('once')) {
                break;
            }

            $sleep = $interval - (time() - $started);
            if ($sleep > 0 && time() + $sleep < $until) {
                sleep($sleep);
            }
        } while (time() + $interval < $until);

        return 0;
    }

    protected function pollOnce(Cmsv6Client $client, DeviceDirectory $directory, PositionMapper $mapper, PositionsStack $stack): int
    {
        $linked = $directory->linkedDevices(); // devIdno => imei

        if (!$linked) {
            return 0;
        }

        $pushed = 0;

        foreach (array_chunk(array_keys($linked), (int) config('cmsv6.sync.chunk', 50)) as $chunk) {
            foreach ($client->deviceStatus($chunk) as $row) {
                $devIdno = (string) ($row['id'] ?? $row['devIdno'] ?? '');

                if (!isset($linked[$devIdno])) {
                    continue;
                }

                // Skip unchanged fixes (offline devices keep returning the same gt)
                $lastKey = 'cmsv6.last_gt.' . $devIdno;
                if (($row['gt'] ?? null) === Cache::get($lastKey)) {
                    continue;
                }

                $position = $mapper->map($row, $linked[$devIdno]);
                if (!$position) {
                    continue;
                }

                $stack->add($position);
                Cache::put($lastKey, $row['gt'], 86400);
                $pushed++;
            }
        }

        return $pushed;
    }
}
