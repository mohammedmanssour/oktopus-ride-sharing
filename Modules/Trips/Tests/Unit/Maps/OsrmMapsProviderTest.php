<?php

namespace Modules\Trips\Tests\Unit\Maps;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Modules\Shared\Support\Point;
use Modules\Trips\Enums\JourneyFailure;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Maps\OsrmMapsProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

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
        Http::fake([self::RouteUrl => function (Request $request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return Http::response($this->fixture('osrm-route.json'));
        }]);

        $this->provider()->journey(...$this->points());

        $this->assertSame([2], $timeouts);
    }

    #[Test]
    public function a_server_error_then_an_answer_gives_the_journey_after_100_ms(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::RouteUrl => Http::sequence()->push('Bad Gateway', 502)->push($this->fixture('osrm-route.json'))]);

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
        Http::fake([self::RouteUrl => Http::sequence()->pushFailedConnection()->push($this->fixture('osrm-route.json'))]);

        $this->assertSame(1_235, $this->provider()->journey(...$this->points())->metres);
    }

    #[Test]
    public function two_server_errors_throw_journey_unavailable_with_the_status_after_2_attempts(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::RouteUrl => Http::response('Bad Gateway', 502)]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::HttpStatus, $failure->reason);
        $this->assertSame(502, $failure->httpStatus);
        $this->assertSame(2, $failure->attempts);
    }

    #[Test]
    public function two_timeouts_throw_journey_unavailable_for_a_timeout(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::RouteUrl => Http::failedConnection('cURL error 28: Operation timed out after 2001 milliseconds')]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::Timeout, $failure->reason);
        $this->assertSame(2, $failure->attempts);
    }

    #[Test]
    public function two_connection_errors_throw_journey_unavailable_without_the_url(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::RouteUrl => Http::failedConnection()]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::Connection, $failure->reason);
        $this->assertSame(2, $failure->attempts);
        $this->assertStringNotContainsString('25.2048', $failure->getMessage());
    }

    #[Test]
    #[TestWith([403])]
    #[TestWith([429])]
    public function a_client_error_throws_journey_unavailable_after_1_attempt(int $status): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        Http::fake([self::RouteUrl => Http::response('Refused', $status)]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::HttpStatus, $failure->reason);
        $this->assertSame($status, $failure->httpStatus);
        $this->assertSame(1, $failure->attempts);
        Sleep::assertNeverSlept();
    }

    #[Test]
    public function an_invalid_query_answer_throws_journey_unavailable_for_an_unexpected_answer_after_1_attempt(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::response($this->fixture('osrm-invalid-query.json'), 400)]);

        $failure = $this->failure();

        $this->assertSame(JourneyFailure::UnexpectedAnswer, $failure->reason);
        $this->assertSame(1, $failure->attempts);
    }

    #[Test]
    public function an_ok_answer_without_a_route_throws_no_road(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::RouteUrl => Http::response(['code' => 'Ok', 'routes' => []])]);

        $this->expectException(NoRoadJourneyException::class);

        $this->provider()->journey(...$this->points());
    }

    private function provider(): OsrmMapsProvider
    {
        return new OsrmMapsProvider('https://osrm.test/', timeoutSeconds: 2, retries: 1);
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
