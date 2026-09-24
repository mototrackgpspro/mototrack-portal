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
     */
    private const BUILTIN_ALERTS = [
        ['name' => 'Ignition On/Off',      'type' => 'ignition',         'data' => []], // no "state" = both ON and OFF
        ['name' => 'Overspeed 80 km/h',    'type' => 'overspeed',        'data' => ['overspeed' => 80]],
        ['name' => 'Stop Duration 10 min', 'type' => 'stop_duration',    'data' => ['stop_duration' => 10]],
        ['name' => 'Offline 30 min',       'type' => 'offline_duration', 'data' => ['offline_duration' => 30]],
        ['name' => 'Idle 15 min',          'type' => 'idle_duration',    'data' => ['idle_duration' => 15]],
        ['name' => 'Move Duration 60 min', 'type' => 'move_duration',    'data' => ['move_duration' => 60]],
        ['name' => 'SOS',                  'type' => 'sos',              'data' => []],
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

    /**
     * Extra notification settings for specific custom events.
     * Accident: trackers repeat the accident alarm many times for one incident,
     * so the push is sent once and repeats within 10 minutes are silent.
     */
    private const EVENT_NOTIFICATION_EXTRAS = [
        'Accident Alert' => ['silent' => ['active' => true, 'input' => 10]],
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

            $alert = Alert::create([
                'user_id'       => $userId,
                'type'          => $definition['type'],
                'name'          => $definition['name'],
                'active'        => 1,
                'notifications' => $this->notifications(),
                'data'          => $definition['data'],
            ]);

            $alertId = $alert->id;
            $this->stats['created']++;
        } elseif ($this->updateExisting) {
            $this->updateAlert($alertId, $definition['data']);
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

        if (!$alertId) {
            $alert = Alert::create([
                'user_id'       => $userId,
                'type'          => 'custom',
                'name'          => $customEvent->message,
                'active'        => 1,
                'notifications' => array_replace_recursive(
                    $this->notifications(),
                    self::EVENT_NOTIFICATION_EXTRAS[$customEvent->message] ?? []
                ),
                'data'          => [],
            ]);

            DB::table('alert_event_pivot')->insert([
                'alert_id' => $alert->id,
                'event_id' => $customEvent->id,
            ]);

            $alertId = $alert->id;
            $this->stats['created']++;
        } elseif ($this->updateExisting) {
            $this->updateAlert($alertId, null, self::EVENT_NOTIFICATION_EXTRAS[$customEvent->message] ?? []);
        } elseif (isset(self::EVENT_NOTIFICATION_EXTRAS[$customEvent->message])) {
            // automatic run: only add the extra settings if the alert doesn't have them yet
            $this->addMissingNotifications($alertId, self::EVENT_NOTIFICATION_EXTRAS[$customEvent->message]);
        }

        $this->attachDevices($alertId, $deviceIds);
    }

    /**
     * Bring an existing default alert to the current config.
     *
     * @param array|null $data built-in limits to set (null = leave data as is)
     */
    private function updateAlert($alertId, ?array $data, array $extraNotifications = [])
    {
        $alert = Alert::find($alertId);

        if (!$alert) {
            return;
        }

        $notifications = is_array($alert->notifications) ? $alert->notifications : [];

        // keep existing channels (sms, email, webhook...), force push / popup / sound on
        $alert->notifications = array_replace_recursive($notifications, $this->notifications(), $extraNotifications);
        $alert->active = 1;

        if (!is_null($data)) {
            $current = is_array($alert->data) ? $alert->data : [];
            $alert->data = array_replace($current, $data);
        }

        if ($alert->isDirty()) {
            $alert->save();
            $this->stats['updated']++;
        }
    }

    private function addMissingNotifications($alertId, array $extra)
    {
        $alert = Alert::find($alertId);

        if (!$alert) {
            return;
        }

        $notifications = is_array($alert->notifications) ? $alert->notifications : [];
        $missing = array_diff_key($extra, $notifications);

        if (!$missing) {
            return;
        }

        $alert->notifications = array_merge($notifications, $missing);
        $alert->save();
        $this->stats['updated']++;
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
