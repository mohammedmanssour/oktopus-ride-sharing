<?php

namespace Modules\Trips\Tests\Unit\Maps;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Shared\Support\Point;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Maps\GoogleMapsProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GoogleMapsProviderTest extends TestCase
{
    private const string ComputeRoutesUrl = 'https://routes.googleapis.com/directions/v2:computeRoutes';

    #[Test]
    public function it_returns_the_road_distance_and_the_predicted_duration(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::ComputeRoutesUrl => Http::response($this->fixture('google-route.json'))]);

        $journey = $this->provider()->journey(...$this->points());

        $this->assertSame(1_235, $journey->metres);
        $this->assertSame(754, $journey->seconds);
    }

    #[Test]
    public function a_fractional_duration_rounds_half_up(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::ComputeRoutesUrl => Http::response($this->fixture('google-route-fractional-duration.json'))]);

        $this->assertSame(755, $this->provider()->journey(...$this->points())->seconds);
    }

    #[Test]
    public function it_asks_for_a_driving_route_without_traffic_with_the_key_and_the_field_mask(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::ComputeRoutesUrl => Http::response($this->fixture('google-route.json'))]);

        $this->provider()->journey(...$this->points());

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::ComputeRoutesUrl
            && $request->header('X-Goog-Api-Key') === ['test-key']
            && $request->header('X-Goog-FieldMask') === ['routes.distanceMeters,routes.duration']
            && $request->data() === [
                'origin' => ['location' => ['latLng' => ['latitude' => 25.2048, 'longitude' => 55.2708]]],
                'destination' => ['location' => ['latLng' => ['latitude' => 25.2144, 'longitude' => 55.2796]]],
                'travelMode' => 'DRIVE',
                'routingPreference' => 'TRAFFIC_UNAWARE',
            ]);
    }

    #[Test]
    public function an_answer_without_routes_throws_no_road(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::ComputeRoutesUrl => Http::response($this->fixture('google-no-route.json'))]);

        $this->expectException(NoRoadJourneyException::class);

        $this->provider()->journey(...$this->points());
    }

    #[Test]
    #[TestWith([403])]
    #[TestWith([500])]
    public function an_error_answer_throws_journey_unavailable(int $status): void
    {
        Http::preventStrayRequests();
        Http::fake([self::ComputeRoutesUrl => Http::response($this->fixture('google-permission-denied.json'), $status)]);

        $this->expectException(JourneyUnavailableException::class);

        $this->provider()->journey(...$this->points());
    }

    #[Test]
    public function a_connection_error_throws_journey_unavailable(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::ComputeRoutesUrl => Http::failedConnection()]);

        $this->expectException(JourneyUnavailableException::class);

        $this->provider()->journey(...$this->points());
    }

    private function provider(): GoogleMapsProvider
    {
        return new GoogleMapsProvider('test-key');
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
