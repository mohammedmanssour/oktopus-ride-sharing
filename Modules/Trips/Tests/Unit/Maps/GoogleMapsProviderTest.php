<?php

namespace Modules\Trips\Tests\Unit\Maps;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Modules\Shared\Support\Point;
use Modules\Trips\Enums\JourneyFailure;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Maps\GoogleMapsProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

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

        try {
            $this->provider()->journey(...$this->points());
        } finally {
            Http::assertSentCount(1);
        }
    }

    #[Test]
    public function each_attempt_waits_for_the_configured_timeout(): void
    {
        Http::preventStrayRequests();
        $timeouts = [];
        Http::fake([self::ComputeRoutesUrl => function (Request $request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return Http::response($this->fixture('google-route.json'));
        }]);

        $this->provider()->journey(...$this->points());

        $this->assertSame([2], $timeouts);
    }

    #[Test]
    public function a_server_error_then_an_answer_gives_the_journey_after_100_ms(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::ComputeRoutesUrl => Http::sequence()->push('Unavailable', 503)->push($this->fixture('google-route.json'))]);

        $journey = $this->provider()->journey(...$this->points());

        $this->assertSame(1_235, $journey->metres);
        Http::assertSentCount(2);
        Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
    }

    #[Test]
    public function a_connection_error_then_an_answer_gives_the_journey(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::ComputeRoutesUrl => Http::sequence()->pushFailedConnection()->push($this->fixture('google-route.json'))]);

        $this->assertSame(1_235, $this->provider()->journey(...$this->points())->metres);
    }

    #[Test]
    public function two_server_errors_throw_journey_unavailable_with_the_status_after_2_attempts(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::ComputeRoutesUrl => Http::response('Internal', 500)]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::HttpStatus, $failure->reason);
        $this->assertSame(500, $failure->httpStatus);
        $this->assertSame(2, $failure->attempts);
    }

    #[Test]
    public function two_timeouts_throw_journey_unavailable_for_a_timeout(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::ComputeRoutesUrl => Http::failedConnection('cURL error 28: Operation timed out after 2001 milliseconds')]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::Timeout, $failure->reason);
        $this->assertSame(2, $failure->attempts);
    }

    #[Test]
    public function two_connection_errors_throw_journey_unavailable_for_a_connection_error(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::ComputeRoutesUrl => Http::failedConnection()]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::Connection, $failure->reason);
        $this->assertSame(2, $failure->attempts);
    }

    #[Test]
    #[TestWith([403])]
    #[TestWith([429])]
    public function a_client_error_throws_journey_unavailable_after_1_attempt(int $status): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::ComputeRoutesUrl => Http::response($this->fixture('google-permission-denied.json'), $status)]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::HttpStatus, $failure->reason);
        $this->assertSame($status, $failure->httpStatus);
        $this->assertSame(1, $failure->attempts);
        Sleep::assertNeverSlept();
    }

    private function provider(): GoogleMapsProvider
    {
        return new GoogleMapsProvider('test-key', timeoutSeconds: 2, retries: 1);
    }

    private function failure(): JourneyUnavailableException
    {
        try {
            $this->provider()->journey(...$this->points());
        } catch (Throwable $thrown) {
            $this->assertInstanceOf(JourneyUnavailableException::class, $thrown);

            return $thrown;
        }

        $this->fail('The provider gave a journey.');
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
