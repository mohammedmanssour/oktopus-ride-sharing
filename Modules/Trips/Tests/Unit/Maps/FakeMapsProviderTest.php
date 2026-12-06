<?php

namespace Modules\Trips\Tests\Unit\Maps;

use Modules\Shared\Support\Distance;
use Modules\Shared\Support\Point;
use Modules\Trips\Enums\JourneyFailure;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Maps\FakeMapsProvider;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FakeMapsProviderTest extends TestCase
{
    /**
     * A straight line of 1,000 m gives a road of 1,300 m; 1,300 m at 30 km/h is 156 s.
     */
    #[Test]
    public function by_default_the_road_is_the_straight_line_times_1_3_driven_at_30_km_per_hour(): void
    {
        $journey = (new FakeMapsProvider)->journey(...$this->pointsApart(1_000));

        $this->assertSame(1_300, $journey->metres);
        $this->assertSame(156, $journey->seconds);
    }

    /**
     * 1,001 × 1.3 = 1,301.3, so 1,301 m; 1,301 × 0.12 = 156.12, so 156 s. 1,005 × 1.3 = 1,306.5, so 1,307 m.
     */
    #[Test]
    public function the_default_journey_rounds_half_up_to_whole_numbers(): void
    {
        $fake = new FakeMapsProvider;

        $this->assertSame(1_301, $fake->journey(...$this->pointsApart(1_001))->metres);
        $this->assertSame(1_307, $fake->journey(...$this->pointsApart(1_005))->metres);
    }

    #[Test]
    public function it_returns_the_journey_a_test_sets(): void
    {
        $journey = (new FakeMapsProvider)->returns(metres: 4_200, seconds: 610)->journey(...$this->pointsApart(1_000));

        $this->assertSame(4_200, $journey->metres);
        $this->assertSame(610, $journey->seconds);
    }

    #[Test]
    public function it_throws_journey_unavailable_when_a_test_makes_it_fail(): void
    {
        $this->expectException(JourneyUnavailableException::class);

        (new FakeMapsProvider)->fails()->journey(...$this->pointsApart(1_000));
    }

    #[Test]
    public function it_throws_journey_unavailable_for_a_timeout_when_a_test_makes_it_time_out(): void
    {
        try {
            (new FakeMapsProvider)->timesOut()->journey(...$this->pointsApart(1_000));
            $this->fail('The fake gave a journey.');
        } catch (JourneyUnavailableException $failure) {
            $this->assertSame(JourneyFailure::Timeout, $failure->reason);
        }
    }

    #[Test]
    public function it_throws_no_road_when_a_test_says_no_road_joins_the_points(): void
    {
        $this->expectException(NoRoadJourneyException::class);

        (new FakeMapsProvider)->findsNoRoad()->journey(...$this->pointsApart(1_000));
    }

    #[Test]
    public function a_failure_applies_to_the_next_call_only(): void
    {
        $fake = (new FakeMapsProvider)->fails();

        try {
            $fake->journey(...$this->pointsApart(1_000));
        } catch (JourneyUnavailableException) {
        }

        $this->assertSame(1_300, $fake->journey(...$this->pointsApart(1_000))->metres);
    }

    #[Test]
    public function assert_not_called_passes_before_any_journey_and_fails_after_one(): void
    {
        $fake = new FakeMapsProvider;
        $fake->assertNotCalled();

        $fake->journey(...$this->pointsApart(1_000));

        $this->expectException(AssertionFailedError::class);
        $fake->assertNotCalled();
    }

    #[Test]
    public function assert_called_times_passes_for_the_number_of_journeys_asked_and_fails_for_another(): void
    {
        $fake = new FakeMapsProvider;
        $fake->journey(...$this->pointsApart(1_000));
        $fake->journey(...$this->pointsApart(1_000));

        $fake->assertCalledTimes(2);

        $this->expectException(AssertionFailedError::class);
        $fake->assertCalledTimes(1);
    }

    /**
     * Two points along the meridian from (0, 0) whose straight-line distance is the given whole metres.
     *
     * @return array{Point, Point}
     */
    private function pointsApart(int $metres): array
    {
        return [
            Point::fromArray(['latitude' => 0.0, 'longitude' => 0.0]),
            Point::fromArray(['latitude' => rad2deg($metres / Distance::EarthRadiusMetres), 'longitude' => 0.0]),
        ];
    }
}
