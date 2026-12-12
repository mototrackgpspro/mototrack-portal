<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tobuli\Entities\Device;
use Tobuli\Services\DeviceDistance;

class DeviceDistanceOdometerTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!class_exists('Eloquent')) {
            class_alias(\Illuminate\Database\Eloquent\Model::class, 'Eloquent');
        }
    }

    private function makeService(array $states, array $preloadedOdometer, float $liveKm = 0.0): DeviceDistance
    {
        $service = new class extends DeviceDistance {
            public float $fakeLiveKm = 0.0;
            public int $liveCalls = 0;

            public function seed(array $states, array $preloadedOdometer, float $liveKm): void
            {
                $this->states = $states;
                $this->preloadedOdometer = $preloadedOdometer;
                $this->fakeLiveKm = $liveKm;
            }

            public function total(Device $device, string $from, string $to): array
            {
                $this->liveCalls++;

                return ['km' => $this->fakeLiveKm, 'gap_km' => 0.0];
            }
        };

        $service->seed($states, $preloadedOdometer, $liveKm);

        return $service;
    }

    private function makeDevice(int $id, ?int $traccarId, float $totalDistanceMetres = 0.0): Device
    {
        $device = $this->getMockBuilder(Device::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getParameter', 'getAttribute'])
            ->getMock();

        $traccar = $traccarId !== null ? (object) ['id' => $traccarId] : null;

        $device->method('getAttribute')->willReturnCallback(function ($key) use ($id, $traccarId, $traccar) {
            if ($key === 'id') {
                return $id;
            }
            if ($key === 'traccar_device_id') {
                return $traccarId;
            }
            if ($key === 'traccar') {
                return $traccar;
            }

            return null;
        });

        $device->method('getParameter')->willReturnCallback(function ($key) use ($totalDistanceMetres) {
            return $key === 'totaldistance' ? $totalDistanceMetres : null;
        });

        return $device;
    }

    public function test_preloaded_odometer_skips_live_query_when_include_live_is_false()
    {
        $service = $this->makeService(
            [10 => (object) ['device_id' => 10, 'traccar_device_id' => 100, 'baseline_km' => 1200.5, 'computed_through' => '2026-12-12 13:00:00']],
            [10 => 345.25],
            12.34
        );
        $device = $this->makeDevice(10, 100, 9999999);

        $this->assertTrue($service->hasPreloadedOdometer(10));
        $this->assertFalse($service->hasPreloadedOdometer(99));
        $this->assertEqualsWithDelta(1545.75, $service->odometerKm($device, false), 0.001);
        $this->assertSame(0, $service->liveCalls);
    }

    public function test_preloaded_odometer_adds_live_km_when_include_live_is_true()
    {
        $pastHour = date('Y-m-d H:00:00', time() - 3600);
        $service = $this->makeService(
            [10 => (object) ['device_id' => 10, 'traccar_device_id' => 100, 'baseline_km' => 1200.5, 'computed_through' => $pastHour]],
            [10 => 345.25],
            12.34
        );
        $device = $this->makeDevice(10, 100, 9999999);

        $this->assertEqualsWithDelta(1558.09, $service->odometerKm($device, true), 0.001);
        $this->assertSame(1, $service->liveCalls);
    }

    public function test_falls_back_to_totaldistance_when_state_missing_or_mismatched()
    {
        $service = $this->makeService(
            [
                20 => false,
                21 => (object) ['device_id' => 21, 'traccar_device_id' => 999, 'baseline_km' => 500, 'computed_through' => '2026-12-12 13:00:00'],
            ],
            [20 => 0.0, 21 => 100.0]
        );

        $this->assertEqualsWithDelta(432.1, $service->odometerKm($this->makeDevice(20, 200, 432100), false), 0.001);
        $this->assertEqualsWithDelta(75.5, $service->odometerKm($this->makeDevice(21, 201, 75500), false), 0.001);
        $this->assertSame(0.0, $service->odometerKm($this->makeDevice(22, null, 75500), false));
    }
}
