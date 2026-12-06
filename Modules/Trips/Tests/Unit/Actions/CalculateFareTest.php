<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cities\Models\Tariff;
use Modules\Trips\Actions\CalculateFare;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CalculateFareTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 500 + 200 × 12.345 (2,469) + 50 × 900 ÷ 60 (750) = 3,719.
     */
    #[Test]
    public function it_is_the_base_fare_plus_the_per_km_fare_for_the_distance_plus_the_per_minute_fare_for_the_duration(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->make();

        $fare = CalculateFare::make()->handle($tariff, 12_345, 900);

        $this->assertSame('3719', $fare->getAmount());
        $this->assertSame('AED', $fare->getCurrency()->getCode());
    }

    /**
     * 500 + 200 × 12.345 (2,469) = 2,969: the per-minute fare adds nothing.
     */
    #[Test]
    public function without_a_predicted_duration_it_is_the_base_fare_plus_the_per_km_fare_for_the_distance(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->make();

        $this->assertSame('2969', CalculateFare::make()->handle($tariff, 12_345, null)->getAmount());
    }

    #[Test]
    public function without_a_predicted_duration_the_minimum_fare_still_wins_for_a_short_trip(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 300, perKmFare: 100, perMinuteFare: 30, minimumFare: 1500)->make();

        $this->assertSame('1500', CalculateFare::make()->handle($tariff, 1_000, null)->getAmount());
    }

    #[Test]
    public function the_minimum_fare_wins_for_a_short_trip(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 300, perKmFare: 100, perMinuteFare: 30, minimumFare: 1500)->make();

        $this->assertSame('1500', CalculateFare::make()->handle($tariff, 1_000, 120)->getAmount());
    }

    #[Test]
    public function half_a_minor_unit_of_the_distance_term_rounds_up(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 500, perKmFare: 250, perMinuteFare: 0, minimumFare: 100)->make();

        $this->assertSame('751', CalculateFare::make()->handle($tariff, 1_002, 0)->getAmount());
    }

    /**
     * 1005 ÷ 1000 × 100 is 100.4999… in floating point; the exact ratio gives 100.5, rounded up to 101.
     */
    #[Test]
    public function the_exact_distance_ratio_does_not_lose_a_minor_unit(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 0, perKmFare: 100, perMinuteFare: 0, minimumFare: 0)->make();

        $this->assertSame('101', CalculateFare::make()->handle($tariff, 1_005, 0)->getAmount());
    }

    /**
     * 1 × 90 ÷ 60 = 1.5, rounded up to 2.
     */
    #[Test]
    public function half_a_minor_unit_of_the_duration_term_rounds_up(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 0, perKmFare: 0, perMinuteFare: 1, minimumFare: 0)->make();

        $this->assertSame('2', CalculateFare::make()->handle($tariff, 0, 90)->getAmount());
    }

    /**
     * 10,000 × 1 ÷ 60 = 166.67, rounded once to 167. A ratio of 1 ÷ 60 cut to 3 decimals gives 160 (0.016)
     * or 170 (0.017): only the product first, then one division, gives 167.
     */
    #[Test]
    public function the_per_minute_product_is_divided_by_60_only_after_the_multiplication(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 0, perKmFare: 0, perMinuteFare: 10_000, minimumFare: 0)->make();

        $this->assertSame('167', CalculateFare::make()->handle($tariff, 0, 1)->getAmount());
    }

    /**
     * A final fare: the trip's distance from the request and 25 minutes from pickup to completion.
     * 300 + 100 × 1.2 (120) + 30 × 1,500 ÷ 60 (750) = 1,170, below the minimum fare.
     */
    #[Test]
    public function the_minimum_fare_wins_for_a_short_final_fare(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 300, perKmFare: 100, perMinuteFare: 30, minimumFare: 1500)->make();

        $this->assertSame('1500', CalculateFare::make()->handle($tariff, 1_200, 1_500)->getAmount());
    }

    /**
     * A final fare with half a minor unit in each term: 250 × 1.002 = 250.5, rounded up to 251;
     * 1 × 90 ÷ 60 = 1.5, rounded up to 2. 251 + 2 = 253, not 252 from rounding the sum once.
     */
    #[Test]
    public function a_final_fare_rounds_half_a_minor_unit_up_in_the_distance_and_the_duration_terms(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 0, perKmFare: 250, perMinuteFare: 1, minimumFare: 0)->make();

        $this->assertSame('253', CalculateFare::make()->handle($tariff, 1_002, 90)->getAmount());
    }
}
