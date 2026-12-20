<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tobuli\Services\TrackDistance;

/**
 * MotoTrack: the distance rules used by every report, the app, the odometer and the Playback total. Pure PHP.
 * ~0.009 degrees of latitude = ~1 km.
 */
class TrackDistanceTest extends TestCase
{
    private function row(string $time, float $lat, float $lng, float $speed, $valid = 1): array
    {
        return ['time' => $time, 'latitude' => $lat, 'longitude' => $lng, 'speed' => $speed, 'valid' => $valid];
    }

    private function total(array $hours): float
    {
        $km = 0.0;
        foreach ($hours as $h) {
            $km += $h['drive'] + $h['gap'];
        }

        return $km;
    }

    public function test_driving_is_counted()
    {
        $hours = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.800, 90.400, 40),
            $this->row('2026-12-06 10:01:30', 23.809, 90.400, 40),
            $this->row('2026-12-06 10:03:00', 23.818, 90.400, 40),
        ]);

        $this->assertEqualsWithDelta(2.0, $this->total($hours), 0.05);
    }

    public function test_points_without_gps_fix_are_not_measured()
    {
        // a "no GPS" point 2 km off the road (mobile-tower location) in the middle of a drive
        $hours = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.800, 90.400, 40),
            $this->row('2026-12-06 10:01:00', 23.800, 90.420, 0, 0),
            $this->row('2026-12-06 10:03:00', 23.818, 90.400, 40),
        ]);

        $this->assertEqualsWithDelta(2.0, $this->total($hours), 0.05);
        $this->assertSame(3, $hours['2026-12-06 10:00:00']['points']);   // still listed
    }

    public function test_rows_without_a_valid_column_count_as_gps_points()
    {
        $hours = TrackDistance::hourly([
            ['time' => '2026-12-06 10:00:00', 'latitude' => 23.800, 'longitude' => 90.400, 'speed' => 40],
            ['time' => '2026-12-06 10:01:30', 'latitude' => 23.809, 'longitude' => 90.400, 'speed' => 40],
        ]);

        $this->assertEqualsWithDelta(1.0, $this->total($hours), 0.05);
    }

    public function test_way_back_from_a_gps_jump_is_not_counted()
    {
        // one wrong point 30 km away for one second: neither the jump nor the way back is driving
        $hours = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.800, 90.400, 40),
            $this->row('2026-12-06 10:00:10', 24.070, 90.400, 40),
            $this->row('2026-12-06 10:30:00', 23.809, 90.400, 40),   // 30 min later, back on the road
            $this->row('2026-12-06 10:31:30', 23.818, 90.400, 40),
        ]);

        // before: the way back (30 km in 30 min = 60 km/h) was counted as a 30 km "gap"
        $this->assertLessThan(2.5, $this->total($hours));
        $this->assertEqualsWithDelta(2.0, $this->total($hours), 0.3);
    }

    public function test_a_different_place_at_the_same_second_is_a_jump()
    {
        $hours = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.800, 90.400, 40),
            $this->row('2026-12-06 10:00:00', 23.850, 90.400, 40),
            $this->row('2026-12-06 10:01:30', 23.809, 90.400, 40),
        ]);

        $this->assertEqualsWithDelta(1.0, $this->total($hours), 0.05);
    }

    public function test_measuring_starts_again_when_the_last_good_point_was_the_wrong_one()
    {
        // the point before the period is wrong (30 km away); the real track must still be counted
        $previous = $this->row('2026-12-06 09:59:50', 24.070, 90.400, 40);

        $rows = [];
        for ($i = 0; $i <= 10; $i++) {
            $rows[] = $this->row(sprintf('2026-12-06 10:%02d:00', $i), 23.800 + $i * 0.009, 90.400, 40);
        }

        $total = $this->total(TrackDistance::hourly($rows, $previous));

        // 10 km driven; the first steps until the restart (3 points) are lost, never the whole drive
        $this->assertGreaterThan(7.5, $total);
        $this->assertLessThan(10.2, $total);
    }

    public function test_drive_while_offline_counts_as_gap()
    {
        $hours = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.800, 90.400, 40),
            $this->row('2026-12-06 11:00:00', 23.890, 90.400, 40),   // 10 km later, an hour later
        ]);

        $this->assertEqualsWithDelta(10.0, $hours['2026-12-06 11:00:00']['gap'], 0.1);
    }

    public function test_gap_uses_the_tracker_odometer_only_when_believable()
    {
        $gap = function ($odometerMetres) {
            $rows = [
                $this->row('2026-12-06 10:00:00', 23.800, 90.400, 40) + ['other' => '<info><odometer>1000000</odometer></info>'],
                $this->row('2026-12-06 11:00:00', 23.890, 90.400, 40),   // 10 km straight line
            ];
            if ($odometerMetres !== null) {
                $rows[1]['other'] = "<info><odometer>{$odometerMetres}</odometer></info>";
            }

            return TrackDistance::hourly($rows)['2026-12-06 11:00:00']['gap'];
        };

        $this->assertEqualsWithDelta(14.0, $gap(1014000), 0.01);   // 14 km by road
        $this->assertEqualsWithDelta(10.0, $gap(null), 0.1);       // no odometer
        $this->assertEqualsWithDelta(10.0, $gap(1005000), 0.1);    // less than the straight line
        $this->assertEqualsWithDelta(10.0, $gap(1040000), 0.1);    // over 3x
    }

    public function test_parked_noise_is_not_counted()
    {
        $hours = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.8000, 90.4000, 0),
            $this->row('2026-12-06 10:01:00', 23.8003, 90.4002, 1),
            $this->row('2026-12-06 10:02:00', 23.7998, 90.3999, 0),
        ]);

        $this->assertSame(0.0, $this->total($hours));
    }

    public function test_ignition_off_low_speed_drift_is_not_counted_but_towing_is()
    {
        // Parked with ignition=false, noisy 6 km/h point 30 m away -> ignored
        $parked = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.8000, 90.4000, 0) + ['other' => '<info><ignition>false</ignition></info>'],
            $this->row('2026-12-06 10:00:20', 23.8003, 90.4000, 6) + ['other' => '<info><ignition>false</ignition></info>'],
            $this->row('2026-12-06 10:00:40', 23.8000, 90.4000, 0) + ['other' => '<info><ignition>false</ignition></info>'],
        ]);
        $this->assertSame(0.0, $this->total($parked));
        $this->assertGreaterThan(0.03, $parked['2026-12-06 10:00:00']['ignored_parked_km']);

        // Being towed (or unwired ACC) at 35 km/h with ignition=false -> still counted
        $towed = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.8000, 90.4000, 35) + ['other' => '<info><ignition>false</ignition></info>'],
            $this->row('2026-12-06 10:01:30', 23.8090, 90.4000, 35) + ['other' => '<info><ignition>false</ignition></info>'],
        ]);
        $this->assertEqualsWithDelta(1.0, $this->total($towed), 0.05);
    }

    public function test_out_and_back_gps_spike_is_ignored()
    {
        // Point B jumps ~111 m sideways in 10 s (40 km/h, under 150 km/h) and snaps straight back in 10 s
        $summary = TrackDistance::summarize([
            $this->row('2026-12-06 10:00:00', 23.8000, 90.4000, 20),
            $this->row('2026-12-06 10:00:10', 23.8010, 90.4000, 30),   // 111 m spike out
            $this->row('2026-12-06 10:00:20', 23.8001, 90.4000, 20),   // back to ~11 m from A
            $this->row('2026-12-06 10:01:50', 23.8091, 90.4000, 40),   // real 1 km drive
        ]);

        // Before: 0.111 + 0.100 + 1.000 = ~1.21 km. After: 0.011 + 1.000 = ~1.01 km.
        $this->assertEqualsWithDelta(1.01, $summary['total'], 0.03);
        $this->assertSame(1, $summary['ignored_jumps']);
        $this->assertGreaterThan(0.18, $summary['ignored_jumps_km']);
    }

    public function test_driving_step_uses_believable_hardware_odometer_never_exceeding_it()
    {
        // Haversine between 23.800 and 23.809 is ~1.001 km; hardware odometer reports 0.995 km (-0.6%)
        $hours = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.800, 90.400, 40) + ['other' => '<info><odometer>1000000</odometer></info>'],
            $this->row('2026-12-06 10:01:30', 23.809, 90.400, 40) + ['other' => '<info><odometer>1000995</odometer></info>'],
        ]);
        $this->assertEqualsWithDelta(0.995, $this->total($hours), 0.001);

        // If hardware odometer resets (negative delta) or jumps above Haversine, fall back cleanly to Haversine
        $reset = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.800, 90.400, 40) + ['other' => '<info><odometer>1000000</odometer></info>'],
            $this->row('2026-12-06 10:01:30', 23.809, 90.400, 40) + ['other' => '<info><odometer>0</odometer></info>'],
        ]);
        $this->assertEqualsWithDelta(1.00, $this->total($reset), 0.02);

        // Hardware odometer unchanged (0 m) on a small <50 m noisy step -> 0 km
        $jitter = TrackDistance::hourly([
            $this->row('2026-12-06 10:00:00', 23.8000, 90.4000, 5) + ['other' => '<info><odometer>1000000</odometer></info>'],
            $this->row('2026-12-06 10:00:10', 23.8002, 90.4000, 5) + ['other' => '<info><odometer>1000000</odometer></info>'],
        ]);
        $this->assertSame(0.0, $this->total($jitter));
    }

    public function test_one_second_points_with_gps_noise_count_the_real_distance()
    {
        // 10 min at 20 km/h (5.56 m/s) = 3.33 km, a point every second with +-3 m GPS noise
        mt_srand(7);
        $rows = [];
        for ($i = 0; $i <= 600; $i++) {
            $lat = 23.800 + ($i * 5.556 + mt_rand(-300, 300) / 100) / 111195;
            $lng = 90.400 + (mt_rand(-300, 300) / 100) / 102000;
            $rows[] = $this->row('2026-12-06 10:' . sprintf('%02d:%02d', intdiv($i, 60), $i % 60), $lat, $lng, 20);
        }

        $this->assertEqualsWithDelta(3.33, $this->total(TrackDistance::hourly($rows)), 0.12);   // every 1 s step gave ~4.9 km
    }

    public function test_stop_and_go_gps_wander_is_not_counted()
    {
        // parked in a yard: 10 min of points wandering within 6 m, speed noise 5 km/h
        mt_srand(3);
        $rows = [];
        for ($i = 0; $i <= 600; $i++) {
            $rows[] = $this->row('2026-12-06 10:' . sprintf('%02d:%02d', intdiv($i, 60), $i % 60),
                23.800 + mt_rand(-300, 300) / 100 / 111195, 90.400 + mt_rand(-300, 300) / 100 / 102000, 5);
        }

        $this->assertLessThan(0.03, $this->total(TrackDistance::hourly($rows)));
    }

    public function test_km_per_point_add_up_to_the_total_and_skip_gps_jumps()
    {
        $rows = [];
        foreach ([
            ['10:00:00', 23.800, 40],
            ['10:00:30', 23.803, 40],
            ['10:01:00', 23.950, 0],    // jumped ~16 km away
            ['10:01:30', 23.806, 40],
            ['10:02:00', 23.809, 40],
        ] as $i => $r) {
            $rows[] = $this->row('2026-12-06 ' . $r[0], $r[1], 90.400, $r[2]) + ['id' => $i + 1];
        }

        $km = TrackDistance::pointKm($rows);

        $this->assertArrayNotHasKey(3, $km);
        $this->assertEqualsWithDelta($this->total(TrackDistance::hourly($rows)), array_sum($km), 0.000001);
        $this->assertEqualsWithDelta(1.0, array_sum($km), 0.02);
    }

    public function test_a_step_is_never_longer_than_the_speed_explains(): void
    {
        // 10 s apart at 40 km/h = 0.111 km a step, but the GPS positions are 0.15 km apart (sideways wander)
        $rows = [];
        for ($i = 0; $i <= 10; $i++) {
            $rows[] = $this->row(date('Y-m-d H:i:s', strtotime('2026-12-06 10:00:00') + $i * 10), 23.800 + $i * 0.00135, 90.400, 40);
        }

        $total = 0;
        foreach (TrackDistance::hourly($rows) as $h) {
            $total += $h['drive'] + $h['gap'];
        }

        $this->assertEqualsWithDelta(1.11, $total, 0.02);
    }

    public function test_the_speed_cap_also_applies_when_the_tracker_sends_its_odometer(): void
    {
        // same sideways wander as above, and the tracker's odometer (metres) follows the GPS positions
        $rows = [];
        for ($i = 0; $i <= 10; $i++) {
            $row = $this->row(date('Y-m-d H:i:s', strtotime('2026-12-06 10:00:00') + $i * 10), 23.800 + $i * 0.00135, 90.400, 40);
            $row['other'] = '<info><odometer>' . (5000000 + $i * 149) . '</odometer></info>';
            $rows[] = $row;
        }

        $total = 0;
        foreach (TrackDistance::hourly($rows) as $h) {
            $total += $h['drive'] + $h['gap'];
        }

        $this->assertEqualsWithDelta(1.11, $total, 0.02);
    }
}
