<?php

namespace Modules\Shared\Tests\Unit\Casts;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Casts\Point;
use Modules\Shared\Support\Point as SupportPoint;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PointTest extends TestCase
{
    #[Test]
    public function it_reads_the_two_columns_named_after_the_attribute_as_a_point(): void
    {
        $point = (new Point)->get($this->mock(Model::class), 'pickup', null, [
            'pickup_latitude' => '25.2048000',
            'pickup_longitude' => '-55.2708000',
            'dropoff_latitude' => '1.0000000',
            'dropoff_longitude' => '2.0000000',
        ]);

        $this->assertInstanceOf(SupportPoint::class, $point);
        $this->assertSame(25.2048, $point->latitude);
        $this->assertSame(-55.2708, $point->longitude);
    }

    #[Test]
    public function it_stores_a_point_in_the_two_columns_named_after_the_attribute(): void
    {
        $columns = (new Point)->set($this->mock(Model::class), 'dropoff', SupportPoint::fromArray(['latitude' => 25.1972, 'longitude' => 55.2744]), []);

        $this->assertSame(['dropoff_latitude' => 25.1972, 'dropoff_longitude' => 55.2744], $columns);
    }

    #[Test]
    public function it_handles_null_values_when_casting(): void
    {
        $this->assertNull((new Point)->get($this->mock(Model::class), 'pickup', null, ['pickup_latitude' => null, 'pickup_longitude' => null]));
        $this->assertSame(
            ['pickup_latitude' => null, 'pickup_longitude' => null],
            (new Point)->set($this->mock(Model::class), 'pickup', null, []),
        );
    }
}
