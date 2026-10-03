<?php

namespace Cmsv6\Console;

use Cmsv6\Cmsv6Client;
use Cmsv6\DeviceDirectory;
use Cmsv6\PositionMapper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Connection check. Run this first:  php artisan cmsv6:test
 * Nothing is written to the database.
 */
class TestCommand extends Command
{
    protected $signature = 'cmsv6:test {--raw : Also print the raw JSON of the first status row}';

    protected $description = 'Test CMSV6 login, list devices and show their live status (read-only)';

    public function handle(Cmsv6Client $client, DeviceDirectory $directory)
    {
        $this->info('1) Login to ' . config('cmsv6.api_url'));
        $jsession = $client->jsession(true);
        $this->line('   OK, jsession = ' . substr($jsession, 0, 8) . '...');

        $this->info('2) Devices visible to the CMSV6 account');
        $devices = $directory->cmsDevices(true);
        Cache::forget('cmsv6.linked');
        $linked = $directory->linkedDevices();

        $rows = [];
        foreach ($devices as $d) {
            $imei = $directory->imeiFor($d['devIdno']);
            $rows[] = [$d['devIdno'], $d['plate'], $d['channels'], $imei, isset($linked[$d['devIdno']]) ? 'YES' : 'no - add device with this IMEI'];
        }
        $this->table(['devIdno', 'Plate', 'Channels', 'MotoTrack IMEI', 'In MotoTrack?'], $rows);

        if (!$devices) {
            $this->warn('No devices returned. Check the account has vehicles assigned.');
            return 0;
        }

        $this->info('3) Live status');
        $status = $client->deviceStatus(array_slice(array_keys($devices), 0, 50));
        $mapper = new PositionMapper(config('cmsv6.sync'));

        $rows = [];
        foreach ($status as $s) {
            $p = $mapper->map($s, $directory->imeiFor((string) ($s['id'] ?? '')));
            $rows[] = [
                $s['id'] ?? '?',
                $s['ol'] ?? '?',
                $s['gt'] ?? '-',
                $p ? round($p['latitude'], 6) . ', ' . round($p['longitude'], 6) : 'no fix',
                $p ? round($p['speed'] * 1.852, 1) . ' km/h' : '-',
                isset($p['attributes']['ignition']) ? ($p['attributes']['ignition'] ? 'ON' : 'OFF') : '-',
            ];
        }
        $this->table(['devIdno', 'Online', 'GPS time', 'Lat, Lng', 'Speed', 'ACC'], $rows);

        if ($this->option('raw') && $status) {
            $this->line(json_encode($status[0], JSON_PRETTY_PRINT));
        }

        $this->info('Done. If the positions look right, set CMSV6_ENABLED=true and run: php artisan cmsv6:sync --once');

        return 0;
    }
}
