<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tobuli\Services\KmCalibration;

class KmCalibrationTest extends TestCase
{
    private function reading(float $odometer, ?float $gps): object
    {
        return (object) ['odometer_km' => $odometer, 'gps_km' => $gps];
    }

    public function test_factor_is_dashboard_km_over_gps_km()
    {
        $result = KmCalibration::calculate([$this->reading(1000, null), $this->reading(1192, 200), $this->reading(1384, 200)]);

        $this->assertSame('ok', $result['status']);
        $this->assertEqualsWithDelta(0.96, $result['factor'], 0.0001);
    }

    public function test_no_correction_until_enough_km()
    {
        $result = KmCalibration::calculate([$this->reading(1000, null), $this->reading(1146, 152)]);

        $this->assertSame('short', $result['status']);
        $this->assertSame(1.0, $result['factor']);
        $this->assertSame(1.0, KmCalibration::calculate([])['factor']);
    }

    public function test_an_implausible_difference_is_not_applied()
    {
        $result = KmCalibration::calculate([$this->reading(1000, null), $this->reading(1300, 400)]);

        $this->assertSame('implausible', $result['status']);
        $this->assertSame(1.0, $result['factor']);
    }
}
