<?php

namespace Modules\Trips\Maps;

use Modules\Shared\Support\Distance;
use Modules\Shared\Support\Point;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Data\JourneyData;
use Modules\Trips\Enums\JourneyFailure;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * A maps provider for tests and local development; it calls no outside service.
 *
 * By default the road is the straight line × 1.3, driven at 30 km/h, each rounded half-up. A test sets
 * an exact journey with returns(), or makes the next call fail with fails(), timesOut() or findsNoRoad().
 * A failure is the provider's last word, after its retries.
 */
class FakeMapsProvider implements MapsProvider
{
    private const float RoadFactor = 1.3;

    /**
     * Seconds per metre at 30 km/h: 3,600 s ÷ 30,000 m.
     */
    private const float SecondsPerMetre = 0.12;

    private ?JourneyData $journey = null;

    private ?Throwable $failure = null;

    private int $calls = 0;

    public function journey(Point $pickup, Point $dropoff): JourneyData
    {
        $this->calls++;

        if ($this->failure) {
            [$failure, $this->failure] = [$this->failure, null];

            throw $failure;
        }

        return $this->journey ?? $this->journeyFromTheStraightLine($pickup, $dropoff);
    }

    public function returns(int $metres, int $seconds): static
    {
        $this->journey = JourneyData::fromArray(['metres' => $metres, 'seconds' => $seconds]);

        return $this;
    }

    public function fails(): static
    {
        $this->failure = new JourneyUnavailableException(JourneyFailure::Connection, attempts: 2);

        return $this;
    }

    public function timesOut(): static
    {
        $this->failure = new JourneyUnavailableException(JourneyFailure::Timeout, attempts: 2);

        return $this;
    }

    public function findsNoRoad(): static
    {
        $this->failure = new NoRoadJourneyException;

        return $this;
    }

    public function assertNotCalled(): void
    {
        Assert::assertSame(0, $this->calls, "The maps provider was called {$this->calls} times.");
    }

    public function assertCalledTimes(int $times): void
    {
        Assert::assertSame($times, $this->calls, "The maps provider was called {$this->calls} times, not {$times}.");
    }

    private function journeyFromTheStraightLine(Point $pickup, Point $dropoff): JourneyData
    {
        $metres = (int) round(Distance::straightLineMetres($pickup, $dropoff) * self::RoadFactor, mode: PHP_ROUND_HALF_UP);

        return JourneyData::fromArray([
            'metres' => $metres,
            'seconds' => (int) round($metres * self::SecondsPerMetre, mode: PHP_ROUND_HALF_UP),
        ]);
    }
}
