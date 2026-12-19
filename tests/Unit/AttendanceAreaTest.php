<?php

namespace Tests\Unit;

use App\Models\AttendanceArea;
use PHPUnit\Framework\TestCase;

class AttendanceAreaTest extends TestCase
{
    /** Persegi sekitar 111 x 111 m (0,001 derajat) di dekat garis khatulistiwa. */
    private function area(int $expansion = 0): AttendanceArea
    {
        return new AttendanceArea([
            'base_geojson' => ['type' => 'Polygon', 'coordinates' => [[[120, -2], [120.001, -2], [120.001, -2.001], [120, -2.001], [120, -2]]]],
            'expansion_m' => $expansion,
        ]);
    }

    public function test_point_inside_has_negative_distance()
    {
        $distance = $this->area()->distanceToEdge(-2.0005, 120.0005);

        $this->assertEqualsWithDelta(-55.6, $distance, 1.0);
        $this->assertTrue($this->area()->contains(-2.0005, 120.0005));
    }

    public function test_point_outside_has_positive_distance()
    {
        // sekitar 22 m di sebelah timur batas
        $distance = $this->area()->distanceToEdge(-2.0005, 120.0012);

        $this->assertEqualsWithDelta(22.2, $distance, 1.0);
        $this->assertFalse($this->area()->contains(-2.0005, 120.0012));
    }

    public function test_expansion_widens_the_area()
    {
        $this->assertTrue($this->area(25)->contains(-2.0005, 120.0012));
        $this->assertFalse($this->area(20)->contains(-2.0005, 120.0012));
    }
}
