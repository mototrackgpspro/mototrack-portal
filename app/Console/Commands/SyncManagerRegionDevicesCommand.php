<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Tobuli\Services\ManagerRegionDevicesService;

/**
 * MotoTrack: links every vehicle of a region to the region's managers (Tobuli\Services\ManagerRegionDevicesService),
 * so a vehicle added to a region customer after the manager was saved also reaches the manager.
 * Scheduled every five minutes (app/Console/Kernel.php); safe to run by hand any time:
 *
 *   php artisan managers:sync-region-devices
 */
class SyncManagerRegionDevicesCommand extends Command
{
    protected $signature = 'managers:sync-region-devices';

    protected $description = 'Give every manager all the vehicles of his region';

    public function handle(ManagerRegionDevicesService $service)
    {
        $added = $service->syncAllManagers();

        $this->info("Vehicles added to managers: {$added}");

        return 0;
    }
}
