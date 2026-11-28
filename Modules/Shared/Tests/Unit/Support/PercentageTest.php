<?php

namespace Modules\Shared\Tests\Unit\Support;

use InvalidArgumentException;
use Modules\Shared\Support\Money;
use Modules\Shared\Support\Percentage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PercentageTest extends TestCase
{
    #[Test]
    #[TestWith([12.5, 101, 13])]
    #[TestWith([10, 125, 13])]
    #[TestWith([10, 124, 12])]
    public function it_gives_the_share_of_money_rounded_half_up_to_whole_minor_units(float|int $percent, int $amount, int $expectedShare): void
    {
        $share = Percentage::fromPercent($percent)->of(Money::fromInt($amount));

        $this->assertSame((string) $expectedShare, $share->getAmount());
    }

    #[Test]
    #[TestWith([0, 0, 0.0])]
    #[TestWith([100, 10000, 100.0])]
    #[TestWith([12.25, 1225, 12.25])]
    #[TestWith(['12.5', 1250, 12.5])]
    public function it_accepts_a_percent_from_0_to_100_with_up_to_two_decimals(float|int|string $percent, int $expectedBasisPoints, float $expectedPercent): void
    {
        $percentage = Percentage::fromPercent($percent);

        $this->assertSame($expectedBasisPoints, $percentage->basisPoints);
        $this->assertSame($expectedPercent, $percentage->toPercent());
    }

    #[Test]
    #[TestWith([120])]
    #[TestWith([-1])]
    #[TestWith([12.345])]
    #[TestWith(['abc'])]
    #[TestWith(["12.5\n"])]
    public function it_rejects_a_percent_outside_0_to_100_or_with_more_than_two_decimals(float|int|string $percent): void
    {
        $this->expectException(InvalidArgumentException::class);

        Percentage::fromPercent($percent);
    }

    #[Test]
    #[TestWith([-1])]
    #[TestWith([10001])]
    public function it_rejects_basis_points_outside_0_to_10000(int $basisPoints): void
    {
        $this->expectException(InvalidArgumentException::class);

        Percentage::fromBasisPoints($basisPoints);
    }
}
