<?php

namespace Tests\Unit;

use App\Console\PositionsWriter;
use PHPUnit\Framework\TestCase;

class ParkedDriftTest extends TestCase
{
    private function held(bool $ignition, float $speed, float $lng, ?float $lastLat = 24.853417): bool
    {
        $writer = new class extends PositionsWriter {
            public $ignition;

            public function __construct() {}

            protected function getEngineStatus($position)
            {
                return $this->ignition;
            }

            public function check($device, $position): bool
            {
                $this->device = $device;

                return $this->isParkedDrift($position);
            }
        };
        $writer->ignition = $ignition;

        $device = (object) ['min_moving_speed' => 6, 'traccar' => (object) [
            'lastValidLatitude' => $lastLat, 'lastValidLongitude' => $lastLat ? 89.349189 : null,
        ]];

        return $writer->check($device, (object) ['latitude' => 24.853417, 'longitude' => $lng, 'speed' => $speed]);
    }

    public function test_point_is_held_only_for_small_jumps_while_parked()
    {
        $this->assertTrue($this->held(false, 0, 89.349389), 'parked, 20 m jump');
        $this->assertFalse($this->held(false, 0, 89.350189), 'parked, moved 100 m');
        $this->assertFalse($this->held(true, 0, 89.349389), 'ignition on');
        $this->assertFalse($this->held(false, 20, 89.349389), 'moving');
        $this->assertFalse($this->held(false, 0, 89.349389, null), 'no earlier location');
    }
}
