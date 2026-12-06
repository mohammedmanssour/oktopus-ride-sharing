<?php

namespace Modules\Trips\Tests\Unit\Maps;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Mockery;
use Modules\Shared\Support\Point;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Maps\CachedMapsProvider;
use Modules\Trips\Maps\FakeMapsProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;
use UnexpectedValueException;

class CachedMapsProviderTest extends TestCase
{
    private FakeMapsProvider $fake;

    private Point $pickup;

    private Point $dropoff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fake = new FakeMapsProvider;
        $this->pickup = $this->point(25.2048, 55.2708);
        $this->dropoff = $this->point(25.2144, 55.2796);
    }

    #[Test]
    public function a_second_journey_between_the_same_points_comes_from_the_cache(): void
    {
        $this->fake->returns(metres: 4_200, seconds: 610);
        $maps = $this->cached();

        $first = $maps->journey($this->pickup, $this->dropoff);
        $second = $maps->journey($this->pickup, $this->dropoff);

        $this->fake->assertCalledTimes(1);
        $this->assertSame(['metres' => 4_200, 'seconds' => 610], $first->toArray());
        $this->assertSame($first->toArray(), $second->toArray());
    }

    #[Test]
    public function points_that_round_to_the_same_4_decimals_share_one_journey(): void
    {
        $maps = $this->cached();

        $maps->journey($this->point(25.20481, 55.27079), $this->point(25.21442, 55.27961));
        $maps->journey($this->point(25.20484, 55.27081), $this->point(25.21438, 55.27958));

        $this->fake->assertCalledTimes(1);
    }

    #[Test]
    public function points_that_differ_in_the_4th_decimal_are_two_journeys(): void
    {
        $maps = $this->cached();

        $maps->journey($this->pickup, $this->dropoff);
        $maps->journey($this->point(25.2049, 55.2708), $this->point(25.2144, 55.2796));

        $this->fake->assertCalledTimes(2);
    }

    #[Test]
    public function a_coordinate_that_rounds_to_minus_zero_shares_the_journey_of_one_that_rounds_to_zero(): void
    {
        $maps = $this->cached();

        $maps->journey($this->point(0.00003, -0.00002), $this->point(0.0144, 0.0));
        $maps->journey($this->point(-0.00003, 0.00002), $this->point(0.0144, 0.0));

        $this->fake->assertCalledTimes(1);
    }

    #[Test]
    public function the_way_back_is_another_journey(): void
    {
        $maps = $this->cached();

        $maps->journey($this->pickup, $this->dropoff);
        $maps->journey($this->dropoff, $this->pickup);

        $this->fake->assertCalledTimes(2);
    }

    #[Test]
    public function another_provider_does_not_get_the_journey_of_the_first(): void
    {
        $this->cached(provider: 'osrm')->journey($this->pickup, $this->dropoff);
        $this->cached(provider: 'google')->journey($this->pickup, $this->dropoff);

        $this->fake->assertCalledTimes(2);
    }

    /**
     * 0.00904° along the equator is 1,005.2 m, so the fake gives 1,005.2 × 1.3 = 1,306.8, 1,307 m.
     * The rounded 0.0090° is 1,000.8 m, which would give 1,301 m.
     */
    #[Test]
    public function the_provider_gets_the_exact_points_not_the_rounded_points(): void
    {
        $journey = $this->cached()->journey($this->point(0.0, 0.0), $this->point(0.0, 0.00904));

        $this->assertSame(1_307, $journey->metres);
    }

    #[Test]
    public function the_journey_stays_in_the_cache_for_its_lifetime_only(): void
    {
        $maps = $this->cached(lifetimeSeconds: 300);
        $maps->journey($this->pickup, $this->dropoff);

        $this->travel(299)->seconds();
        $maps->journey($this->pickup, $this->dropoff);
        $this->fake->assertCalledTimes(1);

        $this->travel(1)->seconds();
        $maps->journey($this->pickup, $this->dropoff);
        $this->fake->assertCalledTimes(2);
    }

    #[Test]
    public function a_lifetime_of_0_turns_the_cache_off_even_for_a_journey_already_in_it(): void
    {
        $this->cached(lifetimeSeconds: 300)->journey($this->pickup, $this->dropoff);
        $maps = $this->cached(lifetimeSeconds: 0);

        $maps->journey($this->pickup, $this->dropoff);
        $maps->journey($this->pickup, $this->dropoff);

        $this->fake->assertCalledTimes(3);
    }

    #[Test]
    #[TestWith(['fails', JourneyUnavailableException::class])]
    #[TestWith(['findsNoRoad', NoRoadJourneyException::class])]
    public function a_provider_that_gives_no_journey_leaves_nothing_in_the_cache(string $failure, string $exception): void
    {
        $maps = $this->cached();
        $this->fake->{$failure}();

        try {
            $maps->journey($this->pickup, $this->dropoff);
            $this->fail('The provider gave a journey.');
        } catch (JourneyUnavailableException|NoRoadJourneyException $thrown) {
            $this->assertInstanceOf($exception, $thrown);
        }

        $this->fake->returns(metres: 4_200, seconds: 610);
        $journey = $maps->journey($this->pickup, $this->dropoff);

        $this->fake->assertCalledTimes(2);
        $this->assertSame(4_200, $journey->metres);
    }

    #[Test]
    public function a_cache_that_fails_to_read_asks_the_provider_and_logs_a_warning_without_coordinates(): void
    {
        Log::spy();
        $cache = Mockery::mock(Repository::class);
        $cache->allows('get')->andThrow(new RuntimeException('Connection refused'));
        $cache->allows('put')->andReturnTrue();
        $this->fake->returns(metres: 4_200, seconds: 610);

        $journey = $this->cached(cache: $cache)->journey($this->pickup, $this->dropoff);

        $this->assertSame(4_200, $journey->metres);
        $this->fake->assertCalledTimes(1);
        Log::shouldHaveReceived('warning')->once()->with(
            'The journey cache failed; the trip request goes on without it.',
            ['operation' => 'read', 'error' => RuntimeException::class],
        );
    }

    #[Test]
    public function a_cache_that_fails_to_write_still_gives_the_journey_and_logs_a_warning(): void
    {
        Log::spy();
        $cache = Mockery::mock(Repository::class);
        $cache->allows('get')->andReturnNull();
        $cache->allows('put')->andThrow(new RuntimeException('Connection refused'));
        $this->fake->returns(metres: 4_200, seconds: 610);

        $journey = $this->cached(cache: $cache)->journey($this->pickup, $this->dropoff);

        $this->assertSame(4_200, $journey->metres);
        $this->fake->assertCalledTimes(1);
        Log::shouldHaveReceived('warning')->once()->with(
            'The journey cache failed; the trip request goes on without it.',
            ['operation' => 'write', 'error' => RuntimeException::class],
        );
    }

    /**
     * @param  mixed  $cached  a value no journey wrote
     */
    #[Test]
    #[TestWith([['metres' => 4_200]])]
    #[TestWith([['metres' => '4200', 'seconds' => 610]])]
    #[TestWith(['a journey'])]
    public function a_cached_value_that_is_not_a_journey_counts_as_a_failed_read(mixed $cached): void
    {
        Log::spy();
        $cache = Mockery::mock(Repository::class);
        $cache->allows('get')->andReturn($cached);
        $cache->allows('put')->andReturnTrue();
        $this->fake->returns(metres: 4_200, seconds: 610);

        $journey = $this->cached(cache: $cache)->journey($this->pickup, $this->dropoff);

        $this->assertSame(['metres' => 4_200, 'seconds' => 610], $journey->toArray());
        $this->fake->assertCalledTimes(1);
        Log::shouldHaveReceived('warning')->once()->with(
            'The journey cache failed; the trip request goes on without it.',
            ['operation' => 'read', 'error' => UnexpectedValueException::class],
        );
    }

    private function cached(string $provider = 'fake', int $lifetimeSeconds = 300, ?Repository $cache = null): CachedMapsProvider
    {
        return new CachedMapsProvider($this->fake, $cache ?? Cache::store(), $provider, $lifetimeSeconds);
    }

    private function point(float $latitude, float $longitude): Point
    {
        return Point::fromArray(['latitude' => $latitude, 'longitude' => $longitude]);
    }
}
