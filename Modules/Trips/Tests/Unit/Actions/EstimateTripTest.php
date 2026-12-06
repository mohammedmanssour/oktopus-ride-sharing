<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cities\Models\Tariff;
use Modules\Trips\Actions\EstimateTrip;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EstimateTripTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_is_the_base_fare_plus_the_per_km_fare_for_the_distance(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, minimumFare: 1000)->make();

        $estimate = EstimateTrip::make()->handle($tariff, 12_345);

        $this->assertSame('2969', $estimate->getAmount());
        $this->assertSame('AED', $estimate->getCurrency()->getCode());
    }

    #[Test]
    public function the_minimum_fare_wins_for_a_short_trip(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 300, perKmFare: 100, minimumFare: 1500)->make();

        $this->assertSame('1500', EstimateTrip::make()->handle($tariff, 1_000)->getAmount());
    }

    #[Test]
    public function half_a_minor_unit_rounds_up(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 500, perKmFare: 250, minimumFare: 100)->make();

        $this->assertSame('751', EstimateTrip::make()->handle($tariff, 1_002)->getAmount());
    }

    /**
     * 1005 ÷ 1000 × 100 is 100.4999… in floating point; the exact ratio gives 100.5, rounded up to 101.
     */
    #[Test]
    public function the_exact_ratio_does_not_lose_a_minor_unit(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 0, perKmFare: 100, minimumFare: 0)->make();

        $this->assertSame('101', EstimateTrip::make()->handle($tariff, 1_005)->getAmount());
    }
}
