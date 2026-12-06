<?php

namespace Modules\Trips\Tests\Unit\Maps;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Shared\Support\Point;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Maps\OsrmMapsProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OsrmMapsProviderTest extends TestCase
{
    private const string RouteUrl = 'https://osrm.test/route/v1/driving/55.2708000,25.2048000;55.2796000,25.2144000?overview=false';

    /**
     * The sample answer has 1,234.5 metres and 260.5 seconds.
     */
    #[Test]
    public function it_returns_the_road_distance_and_the_predicted_duration_rounded_half_up(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::response($this->fixture('osrm-route.json'))]);

        $journey = $this->provider()->journey(...$this->points());

        $this->assertSame(1_235, $journey->metres);
        $this->assertSame(261, $journey->seconds);
    }

    #[Test]
    public function it_asks_for_the_driving_route_with_longitude_before_latitude_and_no_geometry(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::response($this->fixture('osrm-route.json'))]);

        $this->provider()->journey(...$this->points());

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === self::RouteUrl);
    }

    #[Test]
    #[TestWith(['osrm-no-route.json'])]
    #[TestWith(['osrm-no-segment.json'])]
    public function an_answer_that_no_road_joins_the_points_throws_no_road(string $fixture): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::response($this->fixture($fixture), 400)]);

        $this->expectException(NoRoadJourneyException::class);

        $this->provider()->journey(...$this->points());
    }

    #[Test]
    public function an_invalid_query_answer_throws_journey_unavailable(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::response($this->fixture('osrm-invalid-query.json'), 400)]);

        $this->expectException(JourneyUnavailableException::class);

        $this->provider()->journey(...$this->points());
    }

    #[Test]
    public function a_server_error_throws_journey_unavailable(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::response('Bad Gateway', 502)]);

        $this->expectException(JourneyUnavailableException::class);

        $this->provider()->journey(...$this->points());
    }

    #[Test]
    public function an_ok_answer_without_a_route_throws_no_road(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::response(['code' => 'Ok', 'routes' => []])]);

        $this->expectException(NoRoadJourneyException::class);

        $this->provider()->journey(...$this->points());
    }

    #[Test]
    public function a_connection_error_throws_journey_unavailable(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::failedConnection()]);

        $this->expectException(JourneyUnavailableException::class);

        $this->provider()->journey(...$this->points());
    }

    private function provider(): OsrmMapsProvider
    {
        return new OsrmMapsProvider('https://osrm.test/');
    }

    /**
     * @return array{Point, Point}
     */
    private function points(): array
    {
        return [
            Point::fromArray(['latitude' => 25.2048, 'longitude' => 55.2708]),
            Point::fromArray(['latitude' => 25.2144, 'longitude' => 55.2796]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(__DIR__."/../Fixtures/Maps/{$name}"), true, flags: JSON_THROW_ON_ERROR);
    }
}
