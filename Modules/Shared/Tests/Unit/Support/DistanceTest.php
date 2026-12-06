<?php

namespace Modules\Shared\Tests\Unit\Support;

use Modules\Shared\Support\Point;
use Modules\Shared\Support\Distance;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Known distances for the mean Earth radius of 6,371,000 metres: one degree of a great circle is 111,195 m, half of it 20,015,087 m.
 */
class DistanceTest extends TestCase
{
    /**
     * @param  array{float, float}  $from
     * @param  array{float, float}  $to
     */
    #[Test]
    #[TestWith([[25.2048, 55.2708], [25.2048, 55.2708], 0], 'the same point')]
    #[TestWith([[0.0, 0.0], [1.0, 0.0], 111_195], 'one degree of latitude')]
    #[TestWith([[10.0, 30.0], [11.0, 30.0], 111_195], 'one degree of latitude away from the equator')]
    #[TestWith([[0.0, 0.0], [0.0, 1.0], 111_195], 'one degree of longitude on the equator')]
    #[TestWith([[0.0, 0.0], [0.0, 180.0], 20_015_087], 'antipodal points on the equator')]
    #[TestWith([[90.0, 0.0], [-90.0, 0.0], 20_015_087], 'the two poles')]
    public function the_straight_line_distance_is_the_known_distance_within_one_metre(array $from, array $to, int $expectedMetres): void
    {
        $metres = Distance::straightLineMetres($this->point(...$from), $this->point(...$to));

        $this->assertEqualsWithDelta($expectedMetres, $metres, 1);
    }

    #[Test]
    public function the_straight_line_distance_is_the_same_in_both_directions(): void
    {
        $dubai = $this->point(25.2048, 55.2708);
        $abuDhabi = $this->point(24.4539, 54.3773);

        $this->assertSame(
            Distance::straightLineMetres($dubai, $abuDhabi),
            Distance::straightLineMetres($abuDhabi, $dubai),
        );
    }

    /**
     * 0.0000045 degrees of latitude is 0.50038 m and 0.0000040 degrees is 0.44478 m.
     */
    #[Test]
    #[TestWith([0.0000045, 1], 'half a metre and more rounds up')]
    #[TestWith([0.0000040, 0], 'less than half a metre rounds down')]
    public function the_straight_line_distance_is_whole_metres_rounded_half_up(float $latitude, int $expectedMetres): void
    {
        $this->assertSame($expectedMetres, Distance::straightLineMetres($this->point(0.0, 0.0), $this->point($latitude, 0.0)));
    }

    private function point(float $latitude, float $longitude): Point
    {
        return Point::fromArray(['latitude' => $latitude, 'longitude' => $longitude]);
    }
}
