<?php namespace App\Console\Commands;

use Database\Seeders\AlertsTableSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceSensor;

/**
 * Automatic MotoTrack device setup - safe to run every few minutes (cron).
 *
 * For every device:
 *  1. Ignition sensor: if the device has no Ignition/ACC/Engine sensor yet and its tracker
 *     sends an "ignition" or "acc" parameter, the same Ignition sensor you set up by hand is added
 *     (parameter ignition, ON = true, OFF = false - or the acc equivalent).
 *  2. Ignition detection: if the device still detects the engine by GPS and it has an
 *     Ignition/ACC/Engine sensor, it is switched to that sensor (Edit device -> Accuracy).
 *  3. Alerts: every user gets the default alerts, and new devices are attached to them
 *     (same as AlertsTableSeeder, but existing alerts are NOT reset - users' changes are kept).
 *  4. If anything changed, the position workers are told to restart so they load the new setup.
 *
 * It never deletes anything and never touches devices that are already set up.
 *
 *   php artisan devices:auto_setup             # apply
 *   php artisan devices:auto_setup --dry-run   # only show what would change
 *   php artisan devices:auto_setup --device=125
 */
class DevicesAutoSetupCommand extends Command
{
    protected $signature = 'devices:auto_setup
                            {--dry-run : Show what would change without saving}
                            {--device= : Only this device id}
                            {--skip-alerts : Do not provision alerts}';

    protected $description = 'Add the ignition sensor, set ignition detection and attach default alerts for all devices';

    /** sensor types the engine / ignition detection can use */
    private const ENGINE_SENSOR_TYPES = ['ignition', 'acc', 'engine'];

    private $changed = 0;
    private $manual = [];

    public function handle()
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('DRY RUN - nothing is saved');
        }

        $query = Device::with(['traccar', 'sensors', 'users'])->orderBy('id');

        if ($deviceId = $this->option('device')) {
            $query->where('id', $deviceId);
        }

        $query->chunk(200, function ($devices) use ($dryRun) {
            foreach ($devices as $device) {
                try {
                    $this->setupDevice($device, $dryRun);
                } catch (\Throwable $e) {
                    $this->error("Device #{$device->id}: " . $e->getMessage());
                }
            }
        });

        if (!$this->option('skip-alerts')) {
            $this->provisionAlerts($dryRun);
        }

        if ($this->manual) {
            $this->line('');
            $this->warn('Needs manual setup (no ignition/acc parameter sent by the tracker yet):');
            foreach ($this->manual as $text) {
                $this->line('  - ' . $text);
            }
        }

        if ($this->changed && !$dryRun) {
            // position workers cache sensors and alerts per device - make them reload
            Artisan::call('queue:restart');
            $this->info('Workers restart signal sent.');
        }

        $this->info("Done. {$this->changed} change(s).");

        return self::SUCCESS;
    }

    private function setupDevice(Device $device, bool $dryRun)
    {
        if (!$device->traccar) {
            return; // tracker never connected yet - try again next run
        }

        $label = "#{$device->id} \"{$device->name}\" ({$device->imei})";

        $sensor = $device->sensors->first(function ($s) {
            return in_array($s->type, self::ENGINE_SENSOR_TYPES, true);
        });

        // ---- 1. ignition sensor
        if (!$sensor) {
            $definition = $this->detectIgnition($device);

            if (!$definition) {
                if ($device->traccar->server_time) {
                    $this->manual[] = $label;
                }
                return;
            }

            $this->line("{$label}: add Ignition sensor (parameter {$definition['tag_name']}, ON={$definition['on_tag_value']}, OFF={$definition['off_tag_value']})");
            $this->changed++;

            if ($dryRun) {
                $sensor = new DeviceSensor(['type' => 'ignition']);
            } else {
                $sensor = $this->createIgnitionSensor($device, $definition);
            }
        }

        // ---- 2. ignition detection (Edit device -> Accuracy)
        $engineHours  = $device->engine_hours;
        $detectEngine = $device->detect_engine;
        $update = [];

        if (empty($engineHours) || $engineHours === 'gps') {
            $update['engine_hours'] = $sensor->type;

            if (empty($detectEngine) || $detectEngine === 'gps') {
                $update['detect_engine'] = $sensor->type;
            }
        } elseif ($engineHours === 'engine_hours' && (empty($detectEngine) || $detectEngine === 'gps')) {
            $update['detect_engine'] = $sensor->type;
        }

        if ($update) {
            $this->line("{$label}: ignition detection GPS -> {$sensor->type}");
            $this->changed++;

            if (!$dryRun) {
                $device->fill($update);
                $device->save();
            }
        }
    }

    /**
     * Find the tracker's ignition parameter in the latest data (and recent positions).
     */
    private function detectIgnition(Device $device): ?array
    {
        $samples = [];

        $current = $device->getParameters();
        if (is_array($current)) {
            $samples[] = $current;
        }

        try {
            $positions = $device->traccar->positions()->orderBy('time', 'desc')->take(30)->get();

            foreach ($positions as $position) {
                $params = $position->parameters;
                if (is_array($params)) {
                    $samples[] = $params;
                }
            }
        } catch (\Throwable $e) {
            // positions table missing / not reachable - use the latest data only
        }

        foreach (['ignition', 'acc'] as $tag) {
            $values = [];

            foreach ($samples as $params) {
                if (array_key_exists($tag, $params) && is_scalar($params[$tag])) {
                    $values[] = strtolower(trim((string) $params[$tag]));
                }
            }

            if (!$values) {
                continue;
            }

            $values = array_unique($values);

            if (!array_diff($values, ['true', 'false'])) {
                return ['tag_name' => $tag, 'on_tag_value' => 'true', 'off_tag_value' => 'false'];
            }

            if (!array_diff($values, ['1', '0'])) {
                return ['tag_name' => $tag, 'on_tag_value' => '1', 'off_tag_value' => '0'];
            }
        }

        return null;
    }

    /**
     * Same fields the "Add sensor" form saves for an "Ignition ON/OFF" sensor.
     */
    private function createIgnitionSensor(Device $device, array $definition): DeviceSensor
    {
        $defaults = array_fill_keys((new DeviceSensor())->getFillable(), null);
        unset($defaults['value'], $defaults['odometer_value'], $defaults['odometer_value_unit']);

        $userId = optional($device->users->first())->id
            ?? DB::table('users')->where('group_id', 1)->orderBy('id')->value('id');

        $sensor = DeviceSensor::create(array_merge($defaults, [
            'user_id'        => $userId,
            'device_id'      => $device->id,
            'name'           => 'Ignition',
            'type'           => 'ignition',
            'tag_name'       => $definition['tag_name'],
            'on_type'        => 1, // Equals to (=)
            'on_tag_value'   => $definition['on_tag_value'],
            'off_type'       => 1, // Equals to (=)
            'off_tag_value'  => $definition['off_tag_value'],
            'add_to_history' => 1,
            'add_to_graph'   => 0,
        ]));

        // same as the form: store the current value
        try {
            $sensor->setValue($sensor->getValue($device->other));
        } catch (\Throwable $e) {
        }

        return $sensor;
    }

    private function provisionAlerts(bool $dryRun)
    {
        if ($dryRun) {
            $this->line('Alerts: skipped in dry run');
            return;
        }

        $seeder = new AlertsTableSeeder();
        $seeder->updateExisting = false; // keep users' own changes
        $seeder->setCommand($this);
        $seeder->run();

        $stats = $seeder->getStats();
        $this->changed += ($stats['created'] ?? 0) + ($stats['attached'] ?? 0) + ($stats['updated'] ?? 0);
    }
}
