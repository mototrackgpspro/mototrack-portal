<?php

namespace Database\Seeders;

use DB;
use Illuminate\Database\Seeder;

/**
 * Global custom events (events_custom.user_id = NULL).
 *
 * Safe to run again on a live server:
 *   php artisan db:seed --class=CustomEventsTableSeeder --force
 *
 * - missing events are inserted
 * - existing events (same protocol + message) get their conditions / "always" flag updated
 * - nothing is deleted
 *
 * "always" is 0 for every event: the alert fires once when the condition becomes true,
 * not again on every GPS position while it stays true (always = 1 floods the phones).
 */
class CustomEventsTableSeeder extends Seeder
{
    public function run()
    {
        $inserted = 0;
        $updated  = 0;

        foreach ($this->getEvents() as $event) {
            $conditions = serialize($event['conditions']);
            $always     = $event['always'] ?? 0;

            $existing = DB::table('events_custom')
                ->whereNull('user_id')
                ->where('protocol', $event['protocol'])
                ->where('message', $event['message'])
                ->first();

            if ($existing) {
                DB::table('events_custom')
                    ->where('id', $existing->id)
                    ->update([
                        'conditions' => $conditions,
                        'always'     => $always,
                    ]);

                $eventId = $existing->id;
                $updated++;
            } else {
                $eventId = DB::table('events_custom')->insertGetId([
                    'user_id'    => null,
                    'protocol'   => $event['protocol'],
                    'conditions' => $conditions,
                    'message'    => $event['message'],
                    'always'     => $always,
                ]);

                $inserted++;
            }

            $this->syncTags($eventId, $event['conditions']);
        }

        $this->command?->info("Custom events: {$inserted} inserted, {$updated} updated.");
    }

    private function syncTags($eventId, array $conditions)
    {
        DB::table('event_custom_tags')->where('event_custom_id', $eventId)->delete();

        $tags = [];

        foreach ($conditions as $condition) {
            $tags[$condition['tag']] = [
                'event_custom_id' => $eventId,
                'tag'             => $condition['tag'],
            ];
        }

        if (!empty($tags)) {
            DB::table('event_custom_tags')->insert(array_values($tags));
        }
    }

    private function getEvents()
    {
        // Condition types: 1=Equal, 2=More, 3=Less, 4=Not Equal, 5=Empty
        $typeEqual    = 1;
        $typeMore     = 2;
        $typeLess     = 3;

        $events = [];

        // ─── SAFETY & SECURITY ────────────────────────────────────
        $events[] = [
            'protocol'   => '*',
            'message'    => 'SOS Button Pressed',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'sos', 'type' => $typeEqual, 'tag_value' => '1'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Panic Button Triggered',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'panic', 'type' => $typeEqual, 'tag_value' => '1'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Vehicle Towing Detected',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'tow', 'type' => $typeEqual, 'tag_value' => '1'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Vibration Alarm',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'vibration', 'type' => $typeEqual, 'tag_value' => '1'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Hard Braking Detected',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'g sensor', 'type' => $typeLess, 'tag_value' => '-3'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Harsh Acceleration Detected',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'g sensor', 'type' => $typeMore, 'tag_value' => '3'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Sharp Turn Detected',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'g sensor', 'type' => $typeMore, 'tag_value' => '4'],
            ],
        ];

        // ─── ENGINE & IGNITION ────────────────────────────────────
        // kept as events, but AlertsTableSeeder does not create alerts for these two:
        // the built-in "Ignition On/Off" alert already covers them (avoids double pushes)
        $events[] = [
            'protocol'   => '*',
            'message'    => 'Engine Started',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'ignition', 'type' => $typeEqual, 'tag_value' => '1'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Engine Stopped',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'ignition', 'type' => $typeEqual, 'tag_value' => '0'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'High RPM Warning',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'rpm', 'type' => $typeMore, 'tag_value' => '4000'],
            ],
        ];

        // no alert is created for this one (fires on every stop, even with the engine off);
        // the built-in "Idle 15 min" alert is used instead
        $events[] = [
            'protocol'   => '*',
            'message'    => 'Vehicle Idling',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'speed', 'type' => $typeLess, 'tag_value' => '1'],
            ],
        ];

        // ─── SPEED ────────────────────────────────────────────────
        // no alert is created for this one: the built-in "Overspeed 80 km/h" alert covers it
        $events[] = [
            'protocol'   => '*',
            'message'    => 'Overspeed Alert (80 km/h)',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'speed', 'type' => $typeMore, 'tag_value' => '80'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Dangerous Speed (120 km/h)',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'speed', 'type' => $typeMore, 'tag_value' => '120'],
            ],
        ];

        // ─── FUEL & POWER ─────────────────────────────────────────
        $events[] = [
            'protocol'   => '*',
            'message'    => 'Low Fuel Warning (10%)',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'fuel', 'type' => $typeLess, 'tag_value' => '10'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'External Power Disconnected',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'power', 'type' => $typeEqual, 'tag_value' => '0'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'GPS Battery Low',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'battery', 'type' => $typeLess, 'tag_value' => '20'],
            ],
        ];

        // ─── TEMPERATURE ──────────────────────────────────────────
        $events[] = [
            'protocol'   => '*',
            'message'    => 'High Temperature Warning (35°C)',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'temperature', 'type' => $typeMore, 'tag_value' => '35'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Low Temperature Warning (2°C)',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'temperature', 'type' => $typeLess, 'tag_value' => '2'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Cold Chain Temperature Alert',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'temperature1', 'type' => $typeMore, 'tag_value' => '8'],
            ],
        ];

        // ─── BATTERY & CHARGING ───────────────────────────────────
        $events[] = [
            'protocol'   => '*',
            'message'    => 'Main Battery Disconnected',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'charging', 'type' => $typeEqual, 'tag_value' => '0'],
            ],
        ];

        // ─── TRACKER ALARMS ───────────────────────────────────────
        // Most trackers report alarms in the standard "alarm" parameter
        // (e.g. alarm=powerCut) instead of separate tags, so the events above
        // may never match them. These cover the common alarm codes.
        $alarms = [
            'powerCut'         => 'Power Cut Alarm',
            'lowPower'         => 'Low Power Alarm',
            'lowBattery'       => 'Tracker Battery Low Alarm',
            'vibration'        => 'Vibration Alert',
            'tow'              => 'Towing Alert',
            'tampering'        => 'Tamper Alert',
            'removing'         => 'Tracker Removed Alert',
            'gpsAntennaCut'    => 'GPS Antenna Cut Alert',
            'hardBraking'      => 'Hard Braking Alert',
            'hardAcceleration' => 'Hard Acceleration Alert',
            'hardCornering'    => 'Hard Cornering Alert',
            'accident'         => 'Accident Alert',
            'door'             => 'Door Open Alert',
            'fuelLeak'         => 'Fuel Leak Alert',
            'jamming'          => 'GSM Jamming Alert',
        ];

        foreach ($alarms as $code => $message) {
            $events[] = [
                'protocol'   => '*',
                'message'    => $message,
                'always'     => 0,
                'conditions' => [
                    ['tag' => 'alarm', 'type' => $typeEqual, 'tag_value' => $code],
                ],
            ];
        }

        // many trackers report external power as charge=true/false
        $events[] = [
            'protocol'   => '*',
            'message'    => 'Vehicle Power Disconnected',
            'always'     => 0,
            'conditions' => [
                ['tag' => 'charge', 'type' => $typeEqual, 'tag_value' => 'false'],
            ],
        ];

        return $events;
    }
}
