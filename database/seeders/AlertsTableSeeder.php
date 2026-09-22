<?php

namespace Database\Seeders;

use DB;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Tobuli\Entities\Alert;

class AlertsTableSeeder extends Seeder
{
    public function run()
    {
        if (DB::table('alerts')->count() > 0) {
            return;
        }

        $userId = DB::table('users')->where('email', 'admin@admin.com')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        if (!$userId) {
            $this->command?->warn('No users found. Run UsersTableSeeder first.');
            return;
        }

        $devices = DB::table('devices')
            ->join('user_device_pivot', 'devices.id', '=', 'user_device_pivot.device_id')
            ->where('user_device_pivot.user_id', $userId)
            ->pluck('devices.id')
            ->toArray();

        $notifications = [
            'push'  => ['active' => true],
            'sound' => ['active' => true],
        ];

        $this->createBuiltinAlerts($userId, $devices, $notifications);
        $this->createCustomEventAlerts($userId, $devices, $notifications);
    }

    private function createBuiltinAlerts($userId, $devices, $notifications)
    {
        $alerts = [
            [
                'name'   => 'Overspeed 80 km/h',
                'type'   => 'overspeed',
                'active' => 1,
                'data'   => ['overspeed' => 80],
            ],
            [
                'name'   => 'Stop Duration 10 min',
                'type'   => 'stop_duration',
                'active' => 1,
                'data'   => ['stop_duration' => 10],
            ],
            [
                'name'   => 'Offline 30 min',
                'type'   => 'offline_duration',
                'active' => 1,
                'data'   => ['offline_duration' => 30],
            ],
            [
                'name'   => 'Idle 15 min',
                'type'   => 'idle_duration',
                'active' => 1,
                'data'   => ['idle_duration' => 15],
            ],
            [
                'name'   => 'Move Duration 60 min',
                'type'   => 'move_duration',
                'active' => 1,
                'data'   => ['move_duration' => 60],
            ],
        ];

        foreach ($alerts as $attrs) {
            $alert = Alert::create(array_merge($attrs, [
                'user_id'       => $userId,
                'notifications' => $notifications,
            ]));

            if (!empty($devices)) {
                $alert->devices()->sync($devices);
            }
        }

        $this->command?->info('Created ' . count($alerts) . ' built-in alerts.');
    }

    private function createCustomEventAlerts($userId, $devices, $notifications)
    {
        $eventsCustom = DB::table('events_custom')->get();

        if ($eventsCustom->isEmpty()) {
            $this->command?->warn('No events_custom found. Run CustomEventsTableSeeder first.');
            return;
        }

        $count = 0;

        $user = DB::table('users')->where('id', $userId)->first();

        foreach ($eventsCustom as $eventCustom) {
            $alertNotifications = $notifications;

            if ($eventCustom->message === 'External Power Disconnected' && $user->phone_number) {
                $alertNotifications['sms'] = [
                    'active' => true,
                    'input'  => $user->phone_number,
                ];
            }

            $alert = Alert::create([
                'user_id'       => $userId,
                'type'          => 'custom',
                'name'          => $eventCustom->message,
                'active'        => 1,
                'notifications' => $alertNotifications,
                'data'          => [],
            ]);

            DB::table('alert_event_pivot')->insert([
                'alert_id' => $alert->id,
                'event_id' => $eventCustom->id,
            ]);

            if (!empty($devices)) {
                $alert->devices()->sync($devices);
            }

            $count++;
        }

        $this->command?->info('Created ' . $count . ' custom event alerts (linked to events_custom).');
    }
}
