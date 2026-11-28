<?php

namespace Modules\Shared\Tests\Unit\Casts;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Shared\Casts\Percentage;
use Modules\Shared\Support\Percentage as SupportPercentage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PercentageTest extends TestCase
{
    #[Test]
    public function it_reads_basis_points_from_the_column_as_a_percentage(): void
    {
        $percentage = (new Percentage)->get($this->mock(Model::class), 'platform_fee', 1250, []);

        $this->assertInstanceOf(SupportPercentage::class, $percentage);
        $this->assertSame(12.5, $percentage->toPercent());
    }

    #[Test]
    public function it_handles_null_values_when_casting(): void
    {
        $this->assertNull((new Percentage)->get($this->mock(Model::class), 'platform_fee', null, []));
        $this->assertNull((new Percentage)->set($this->mock(Model::class), 'platform_fee', null, []));
    }

    #[Test]
    public function it_stores_a_percentage_or_a_percent_number_as_basis_points(): void
    {
        $fromPercentage = (new Percentage)->set($this->mock(Model::class), 'platform_fee', SupportPercentage::fromPercent(12.25), []);
        $fromPercentNumber = (new Percentage)->set($this->mock(Model::class), 'platform_fee', 12.5, []);

        $this->assertSame(1225, $fromPercentage);
        $this->assertSame(1250, $fromPercentNumber);
    }

    #[Test]
    public function it_rejects_storing_a_percent_above_100(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Percentage)->set($this->mock(Model::class), 'platform_fee', 120, []);
    }
}
