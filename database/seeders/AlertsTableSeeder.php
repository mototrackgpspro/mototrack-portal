<?php

namespace Database\Seeders;

use DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Tobuli\Entities\Alert;

/**
 * Gives EVERY user that has devices the default MotoTrack alerts, attached to all of their devices,
 * with push + popup + sound notifications.
 *
 * Safe to run again on a live server (e.g. after new users / devices are added):
 *   php artisan db:seed --class=CustomEventsTableSeeder --force
 *   php artisan db:seed --class=AlertsTableSeeder --force
 *
 * - a default alert is created when the user doesn't have it yet
 * - existing default alerts (same user + type + name, or custom alerts linked to the global
 *   custom events) are UPDATED to the config below: switched on, push + popup + sound enabled
 *   (other channels like SMS / email are kept), built-in limits reset to the default values,
 *   and all of the user's devices attached
 * - if the user made their own alert of a built-in type under another name, it is left alone
 * - nothing is deleted
 */
class AlertsTableSeeder extends Seeder
{
    /**
     * Built-in alerts. data keys are the alert "properties" (see Tobuli\Entities\Alert).
     * Only Ignition On/Off and Overspeed are ON by default; the rest are created OFF so customers
     * can enable them anytime from the app's Alarm Settings (Geofence, Device Expiry, and Bill
     * Payments are handled separately and remain ON).
     */
    private const BUILTIN_ALERTS = [
        ['name' => 'Ignition On/Off',      'type' => 'ignition',         'data' => [], 'active' => 1], // no "state" = both ON and OFF
        ['name' => 'Overspeed 80 km/h',    'type' => 'overspeed',        'data' => ['overspeed' => 80], 'active' => 1],
        ['name' => 'Stop Duration 10 min', 'type' => 'stop_duration',    'data' => ['stop_duration' => 10], 'active' => 0],
        ['name' => 'Offline 30 min',       'type' => 'offline_duration', 'data' => ['offline_duration' => 30], 'active' => 0],
        ['name' => 'Idle 15 min',          'type' => 'idle_duration',    'data' => ['idle_duration' => 15], 'active' => 0],
        ['name' => 'Move Duration 60 min', 'type' => 'move_duration',    'data' => ['move_duration' => 60], 'active' => 0],
        ['name' => 'SOS',                  'type' => 'sos',              'data' => [], 'active' => 0],
    ];

    /**
     * Global custom events that are ON by default (Power Cut).
     * All other global custom events are provisioned OFF so customers can toggle them ON in the app.
     */
    private const DEFAULT_ON_CUSTOM_EVENTS = [
        'Power Cut Alarm',
        'Vehicle Power Disconnected',
        'External Power Disconnected',
    ];

    /**
     * Custom events that don't get their own alert, because a built-in alert above
     * already sends the same notification (otherwise users get every push twice).
     */
    private const SKIP_CUSTOM_EVENTS = [
        'Engine Started',            // = Ignition On/Off
        'Engine Stopped',            // = Ignition On/Off
        'Overspeed Alert (80 km/h)', // = Overspeed 80 km/h
        'Vehicle Idling',            // = Idle 15 min (the custom one fires on every stop, engine off too)
    ];

    private $stats = ['users' => 0, 'created' => 0, 'updated' => 0, 'attached' => 0, 'skipped' => 0, 'disabled' => 0];

    /**
     * true  = manual seeder run: existing default alerts are reset to the config below
     * false = automatic run (devices:auto_setup): only create missing alerts and attach new devices,
     *         so users' own changes to their alerts are kept
     */
    public $updateExisting = true;

    public function getStats(): array
    {
        return $this->stats;
    }

    public function run()
    {
        Model::unguarded(function () {
            $customEvents = DB::table('events_custom')
                ->whereNull('user_id')
                ->whereNotIn('message', self::SKIP_CUSTOM_EVENTS)
                ->get(['id', 'message']);

            if ($customEvents->isEmpty()) {
                $this->command?->warn('No global custom events found. Run CustomEventsTableSeeder first.');
            }

            if ($this->updateExisting) {
                $this->disableDuplicateCustomAlerts();
            }

            $userIds = DB::table('user_device_pivot')
                ->join('users', 'users.id', '=', 'user_device_pivot.user_id')
                ->distinct()
                ->orderBy('user_device_pivot.user_id')
                ->pluck('user_device_pivot.user_id');

            foreach ($userIds as $userId) {
                $deviceIds = DB::table('user_device_pivot')
                    ->where('user_id', $userId)
                    ->pluck('device_id')
                    ->all();

                if (empty($deviceIds)) {
                    continue;
                }

                $this->stats['users']++;

                foreach (self::BUILTIN_ALERTS as $definition) {
                    $this->provisionBuiltin($userId, $deviceIds, $definition);
                }

                foreach ($customEvents as $customEvent) {
                    $this->provisionCustom($userId, $deviceIds, $customEvent);
                }
            }
        });

        $s = $this->stats;
        $this->command?->info(
            "Alerts: {$s['users']} users, {$s['created']} created, {$s['updated']} updated, {$s['attached']} device links added, "
            . "{$s['skipped']} skipped (user has own alert of that type), {$s['disabled']} duplicate alerts switched off."
        );
    }

    private function notifications()
    {
        return [
            'push'  => ['active' => true],
            'popup' => ['active' => true, 'input' => 10],
            'sound' => ['active' => true],
        ];
    }

    private function provisionBuiltin($userId, array $deviceIds, array $definition)
    {
        $alertId = DB::table('alerts')
            ->where('user_id', $userId)
            ->where('type', $definition['type'])
            ->where('name', $definition['name'])
            ->value('id');

        if (!$alertId) {
            // the user already set up their own alert of this type -> respect it, no duplicate
            $hasOwn = DB::table('alerts')
                ->where('user_id', $userId)
                ->where('type', $definition['type'])
                ->exists();

            if ($hasOwn) {
                $this->stats['skipped']++;
                return;
            }

            $defaultActive = (int) ($definition['active'] ?? 0);

            $alert = Alert::create([
                'user_id'       => $userId,
                'type'          => $definition['type'],
                'name'          => $definition['name'],
                'active'        => $defaultActive,
                'notifications' => $this->notifications(),
                'data'          => $definition['data'],
            ]);

            $alertId = $alert->id;
            $this->stats['created']++;
        } elseif ($this->updateExisting) {
            $this->updateAlert($alertId, $definition['data'], (int) ($definition['active'] ?? 0));
        }

        $this->attachDevices($alertId, $deviceIds);
    }

    private function provisionCustom($userId, array $deviceIds, $customEvent)
    {
        // default custom alert = custom alert of this user linked to this global event
        $alertId = DB::table('alerts')
            ->join('alert_event_pivot', 'alert_event_pivot.alert_id', '=', 'alerts.id')
            ->where('alerts.user_id', $userId)
            ->where('alerts.type', 'custom')
            ->where('alert_event_pivot.event_id', $customEvent->id)
            ->value('alerts.id');

        $defaultActive = in_array($customEvent->message, self::DEFAULT_ON_CUSTOM_EVENTS, true) ? 1 : 0;

        if (!$alertId) {
            $alert = Alert::create([
                'user_id'       => $userId,
                'type'          => 'custom',
                'name'          => $customEvent->message,
                'active'        => $defaultActive,
                'notifications' => $this->notifications(),
                'data'          => [],
            ]);

            DB::table('alert_event_pivot')->insert([
                'alert_id' => $alert->id,
                'event_id' => $customEvent->id,
            ]);

            $alertId = $alert->id;
            $this->stats['created']++;
        } elseif ($this->updateExisting) {
            $this->updateAlert($alertId, null, $defaultActive);
        }

        $this->attachDevices($alertId, $deviceIds);
    }

    /**
     * Bring an existing default alert to the current config.
     *
     * @param array|null $data built-in limits to set (null = leave data as is)
     */
    private function updateAlert($alertId, ?array $data, int $active = 1)
    {
        $alert = Alert::find($alertId);

        if (!$alert) {
            return;
        }

        $notifications = is_array($alert->notifications) ? $alert->notifications : [];

        // keep existing channels (sms, email, webhook...), ensure push / popup / sound are ready when enabled
        $alert->notifications = array_replace_recursive($notifications, $this->notifications());
        $alert->active = $active;

        if (!is_null($data)) {
            $current = is_array($alert->data) ? $alert->data : [];
            $alert->data = array_replace($current, $data);
        }

        if ($alert->isDirty()) {
            $alert->save();
            $this->stats['updated']++;
        }
    }

    private function attachDevices($alertId, array $deviceIds)
    {
        $attached = DB::table('alert_device')
            ->where('alert_id', $alertId)
            ->pluck('device_id')
            ->all();

        $missing = array_values(array_diff($deviceIds, $attached));

        if (empty($missing)) {
            return;
        }

        DB::table('alert_device')->insert(array_map(function ($deviceId) use ($alertId) {
            return ['alert_id' => $alertId, 'device_id' => $deviceId];
        }, $missing));

        $this->stats['attached'] += count($missing);
    }

    /**
     * The old seeder created custom alerts for the events in SKIP_CUSTOM_EVENTS.
     * They duplicate the built-in alerts, so they are switched off (not deleted).
     * Only alerts that are linked to nothing but those global events are touched.
     */
    private function disableDuplicateCustomAlerts()
    {
        $skipEventIds = DB::table('events_custom')
            ->whereNull('user_id')
            ->whereIn('message', self::SKIP_CUSTOM_EVENTS)
            ->pluck('id')
            ->all();

        if (empty($skipEventIds)) {
            return;
        }

        $alertIds = DB::table('alerts')
            ->join('alert_event_pivot', 'alert_event_pivot.alert_id', '=', 'alerts.id')
            ->where('alerts.type', 'custom')
            ->where('alerts.active', 1)
            ->whereIn('alert_event_pivot.event_id', $skipEventIds)
            ->whereIn('alerts.name', self::SKIP_CUSTOM_EVENTS)
            ->distinct()
            ->pluck('alerts.id')
            ->all();

        foreach ($alertIds as $alertId) {
            $linkedToOthers = DB::table('alert_event_pivot')
                ->where('alert_id', $alertId)
                ->whereNotIn('event_id', $skipEventIds)
                ->exists();

            if ($linkedToOthers) {
                continue;
            }

            DB::table('alerts')->where('id', $alertId)->update(['active' => 0]);
            $this->stats['disabled']++;
        }
    }
}
