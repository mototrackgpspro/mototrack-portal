<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tobuli\Services\ParkedLocationHold as Hold;

class ParkedLocationHoldTest extends TestCase
{
    // about 1 m north = 0.000009 degrees
    private function run_(array $reports)
    {
        $state = [];
        $shown = null;
        foreach ($reports as [$meters, $speed, $time, $engine]) {
            $fix = ['lat' => 24.85 + $meters * 0.000009, 'lng' => 89.35, 'speed' => $speed, 'time' => $time];
            [$state, $hold] = Hold::step($state, $fix, $engine, 6);
            $shown = (int) round((($hold ?: $fix)['lat'] - 24.85) / 0.000009);
        }

        return $shown;
    }

    public function test_drift_after_parking_is_ignored()
    {
        $this->assertSame(100, $this->run_([[0, 30, 0, true], [100, 15, 15, true], [195, 0, 60, false], [210, 0, 3600, false]]));
    }

    public function test_jump_just_before_parking_uses_the_point_before_it()
    {
        $this->assertSame(100, $this->run_([[100, 15, 0, true], [200, 8, 3, true], [200, 0, 30, false]]));
    }

    public function test_engine_on_shows_the_real_location_again()
    {
        $this->assertSame(250, $this->run_([[100, 15, 0, true], [190, 0, 30, false], [250, 0, 60, true]]));
    }

    public function test_tow_is_shown_after_three_far_reports()
    {
        $tow = [[100, 15, 0, true], [110, 0, 30, false], [500, 20, 60, false], [900, 20, 90, false]];
        $this->assertSame(100, $this->run_($tow));
        $tow[] = [1400, 20, 120, false];
        $this->assertSame(1400, $this->run_($tow));
    }

    public function test_one_wild_point_does_not_release()
    {
        $this->assertSame(100, $this->run_([[100, 15, 0, true], [110, 0, 30, false], [800, 0, 60, false], [120, 0, 90, false], [900, 0, 120, false]]));
        // the same wild point repeated by heartbeats
        $this->assertSame(100, $this->run_([[100, 15, 0, true], [110, 0, 30, false], [800, 0, 60, false], [800, 0, 60, false], [800, 0, 60, false], [800, 0, 60, false]]));
    }

    public function test_nothing_is_held_without_a_nearby_driving_point()
    {
        $this->assertSame(190, $this->run_([[190, 0, 30, false]]));
        $this->assertSame(1500, $this->run_([[100, 15, 0, true], [1500, 0, 5000, false]]));
    }

    public function test_a_report_that_does_not_say_engine_keeps_the_last_state()
    {
        $this->assertSame(100, $this->run_([[100, 15, 0, true], [150, 0, 30, false], [190, 0, 60, null]]));
    }
}
