<?php

namespace Database\Seeders;

use DB;
use Illuminate\Database\Seeder;

class CustomEventsTableSeeder extends Seeder
{
    public function run()
    {
        if (DB::table('events_custom')->count() > 0) {
            return;
        }

        $events = $this->getEvents();

        foreach ($events as $event) {
            $conditions = serialize($event['conditions']);

            DB::table('events_custom')->insert([
                'user_id'    => null,
                'protocol'   => $event['protocol'],
                'conditions' => $conditions,
                'message'    => $event['message'],
                'always'     => $event['always'] ?? 0,
            ]);

            $eventId = DB::getPdo()->lastInsertId();

            $tags = [];
            foreach ($event['conditions'] as $condition) {
                $tags[] = [
                    'event_custom_id' => $eventId,
                    'tag'             => $condition['tag'],
                ];
            }

            if (!empty($tags)) {
                DB::table('event_custom_tags')->insert($tags);
            }
        }
    }

    private function getEvents()
    {
        // Condition types: 1=Equal, 2=More, 3=Less, 4=Not Equal, 5=Empty
        $typeEqual    = 1;
        $typeMore     = 2;
        $typeLess     = 3;
        $typeNotEqual = 4;
        $typeEmpty    = 5;

        $events = [];

        // ─── SAFETY & SECURITY ────────────────────────────────────
        $events[] = [
            'protocol'   => '*',
            'message'    => 'SOS Button Pressed',
            'always'     => 1,
            'conditions' => [
                ['tag' => 'sos', 'type' => $typeEqual, 'tag_value' => '1'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Panic Button Triggered',
            'always'     => 1,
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
            'always'     => 1,
            'conditions' => [
                ['tag' => 'rpm', 'type' => $typeMore, 'tag_value' => '4000'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Vehicle Idling',
            'always'     => 1,
            'conditions' => [
                ['tag' => 'speed', 'type' => $typeLess, 'tag_value' => '1'],
            ],
        ];

        // ─── SPEED ────────────────────────────────────────────────
        $events[] = [
            'protocol'   => '*',
            'message'    => 'Overspeed Alert (80 km/h)',
            'always'     => 1,
            'conditions' => [
                ['tag' => 'speed', 'type' => $typeMore, 'tag_value' => '80'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Dangerous Speed (120 km/h)',
            'always'     => 1,
            'conditions' => [
                ['tag' => 'speed', 'type' => $typeMore, 'tag_value' => '120'],
            ],
        ];

        // ─── FUEL & POWER ─────────────────────────────────────────
        $events[] = [
            'protocol'   => '*',
            'message'    => 'Low Fuel Warning (10%)',
            'always'     => 1,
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
            'always'     => 1,
            'conditions' => [
                ['tag' => 'battery', 'type' => $typeLess, 'tag_value' => '20'],
            ],
        ];

        // ─── TEMPERATURE ──────────────────────────────────────────
        $events[] = [
            'protocol'   => '*',
            'message'    => 'High Temperature Warning (35°C)',
            'always'     => 1,
            'conditions' => [
                ['tag' => 'temperature', 'type' => $typeMore, 'tag_value' => '35'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Low Temperature Warning (2°C)',
            'always'     => 1,
            'conditions' => [
                ['tag' => 'temperature', 'type' => $typeLess, 'tag_value' => '2'],
            ],
        ];

        $events[] = [
            'protocol'   => '*',
            'message'    => 'Cold Chain Temperature Alert',
            'always'     => 1,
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

        return $events;
    }
}
