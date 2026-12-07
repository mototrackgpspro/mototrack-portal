<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tobuli\Services\DevicePostmortem;

/**
 * MotoTrack: the Device Postmortem analysis (admin page). Pure PHP, no database.
 */
class DevicePostmortemTest extends TestCase
{
    /** ~0.009 degrees of latitude = ~1 km */
    private function point(string $time, float $lat, float $lng, float $speed, bool $valid = true, float $distanceKm = 0, array $params = []): array
    {
        return [
            'id' => null, 'time' => $time, 'device_time' => $time, 'server_time' => $time,
            'lat' => $lat, 'lng' => $lng, 'speed' => $speed, 'valid' => $valid,
            'distance' => $distanceKm, 'params' => $params,
        ];
    }

    public function test_km_matches_a_known_distance()
    {
        // 1 degree of latitude is about 111.2 km
        $this->assertEqualsWithDelta(111.2, DevicePostmortem::km(23.0, 90.0, 24.0, 90.0), 0.2);
    }

    public function test_driving_distance_is_counted()
    {
        $r = DevicePostmortem::analyze([
            $this->point('2026-12-06 10:00:00', 23.800, 90.400, 30),
            $this->point('2026-12-06 10:02:00', 23.809, 90.400, 30, true, 1.0),
            $this->point('2026-12-06 10:04:00', 23.818, 90.400, 30, true, 1.0),
        ]);

        $this->assertEqualsWithDelta(2.0, $r['summary']['real_km'], 0.05);
        $this->assertSame(0, $r['summary']['drift_points']);
        $this->assertSame('ok', $r['findings'][0]['level']);
    }

    public function test_parked_drift_adds_no_km_and_is_reported()
    {
        // stops at home, then at night the GPS says it is 2 km away while speed is 0, then back home
        $r = DevicePostmortem::analyze([
            $this->point('2026-12-06 20:00:00', 23.800, 90.400, 25),
            $this->point('2026-12-06 20:05:00', 23.809, 90.400, 0, true, 1.0),
            $this->point('2026-12-07 02:00:00', 23.827, 90.400, 0, true, 2.0),
            $this->point('2026-12-07 03:00:00', 23.809, 90.400, 0, true, 2.0),
        ]);

        $s = $r['summary'];
        $this->assertEqualsWithDelta(1.0, $s['real_km'], 0.05);   // only the drive home
        $this->assertSame(1, $s['drift_points']);
        $this->assertEqualsWithDelta(2.0, $s['max_drift_km'], 0.05);
        $this->assertEqualsWithDelta(5.0, $s['system_km'], 0.001); // what reports counted
        $this->assertContains('drift', $r['rows'][2]['flags']);
        $this->assertSame('bad', $r['findings'][0]['level']);
    }

    public function test_impossible_jump_is_not_counted()
    {
        // 10 km in 10 seconds while "driving" = impossible
        $r = DevicePostmortem::analyze([
            $this->point('2026-12-06 10:00:00', 23.800, 90.400, 40),
            $this->point('2026-12-06 10:00:10', 23.890, 90.400, 40),
            $this->point('2026-12-06 10:01:10', 23.803, 90.400, 40),
        ]);

        $this->assertSame(1, $r['summary']['impossible']);
        $this->assertLessThan(0.5, $r['summary']['real_km']);
    }

    public function test_no_gps_points_gaps_and_late_uploads()
    {
        $late = $this->point('2026-12-06 11:00:00', 23.801, 90.400, 0);
        $late['server_time'] = '2026-12-06 11:20:00';

        $r = DevicePostmortem::analyze([
            $this->point('2026-12-06 10:00:00', 23.800, 90.400, 0),
            $this->point('2026-12-06 10:01:00', 23.830, 90.430, 0, false),
            $late,
            $this->point('2026-12-06 11:01:00', 0, 0, 0, false),
        ]);

        $s = $r['summary'];
        $this->assertSame(2, $s['no_gps_points']);
        $this->assertSame(1, $s['zero_points']);
        $this->assertSame(1, $s['gaps']);
        $this->assertSame(3540, $s['longest_gap_s']);
        $this->assertSame(1, $s['late_points']);
        $this->assertSame(0.0, $s['real_km']);
    }

    public function test_ignition_changes_and_weak_signal()
    {
        $r = DevicePostmortem::analyze([
            $this->point('2026-12-06 10:00:00', 23.800, 90.400, 0, true, 0, ['ignition' => 'true', 'sat' => '9']),
            $this->point('2026-12-06 10:01:00', 23.800, 90.400, 0, true, 0, ['ignition' => 'true', 'sat' => '8']),
            $this->point('2026-12-06 10:02:00', 23.800, 90.400, 0, true, 0, ['ignition' => 'false', 'sat' => '2']),
        ]);

        $this->assertCount(2, $r['ignition']);
        $this->assertFalse($r['ignition'][1]['on']);
        $this->assertSame(1, $r['summary']['weak_points']);
    }

    public function test_empty_period()
    {
        $r = DevicePostmortem::analyze([]);

        $this->assertSame(0, $r['summary']['points']);
        $this->assertSame('bad', $r['findings'][0]['level']);
    }
}
