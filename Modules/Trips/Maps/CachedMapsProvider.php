<?php

namespace Modules\Trips\Maps;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;
use Modules\Shared\Support\Point;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Data\JourneyData;
use Throwable;
use UnexpectedValueException;

/**
 * A maps provider that keeps each journey the wrapped provider gives, for a while (`trips.maps.cache_seconds`).
 * A lifetime of 0 turns the cache off: every journey comes from the provider.
 *
 * Only a journey goes in the cache: a fallback or a "no road" answer passes up and leaves nothing. A cache
 * that fails does not fail the trip request: the provider answers, and the failure is logged.
 */
class CachedMapsProvider implements MapsProvider
{
    public function __construct(
        public readonly MapsProvider $provider,
        private readonly Repository $cache,
        private readonly string $providerName,
        private readonly int $lifetimeSeconds,
    ) {}

    public function journey(Point $pickup, Point $dropoff): JourneyData
    {
        if ($this->lifetimeSeconds <= 0) {
            return $this->provider->journey($pickup, $dropoff);
        }

        $key = $this->key($pickup, $dropoff);

        $cached = $this->read($key);

        if ($cached) {
            return $cached;
        }

        $journey = $this->provider->journey($pickup, $dropoff);

        $this->write($key, $journey);

        return $journey;
    }

    /**
     * A value that is not a journey counts as a failed read, so the provider answers.
     */
    private function read(string $key): ?JourneyData
    {
        try {
            $cached = $this->cache->get($key);

            return $cached ? $this->journeyFrom($cached) : null;
        } catch (Throwable $failure) {
            $this->logFailure('read', $failure);

            return null;
        }
    }

    /**
     * @throws UnexpectedValueException when the value is not the metres and the seconds of a journey
     */
    private function journeyFrom(mixed $cached): JourneyData
    {
        if (! is_array($cached) || ! is_int($cached['metres'] ?? null) || ! is_int($cached['seconds'] ?? null)) {
            throw new UnexpectedValueException('The cached value is not a journey.');
        }

        return JourneyData::fromArray($cached);
    }

    private function write(string $key, JourneyData $journey): void
    {
        try {
            $this->cache->put($key, $journey->toArray(), $this->lifetimeSeconds);
        } catch (Throwable $failure) {
            $this->logFailure('write', $failure);
        }
    }

    /**
     * No key and no coordinates: they show where the rider is.
     */
    private function logFailure(string $operation, Throwable $failure): void
    {
        Log::warning('The journey cache failed; the trip request goes on without it.', [
            'operation' => $operation,
            'error' => $failure::class,
        ]);
    }

    /**
     * The provider, then the pickup, then the drop-off: the way back is another journey.
     */
    private function key(Point $pickup, Point $dropoff): string
    {
        return "trips:journey:{$this->providerName}:{$this->rounded($pickup)}:{$this->rounded($dropoff)}";
    }

    /**
     * Each coordinate rounded half-up to 4 decimals, about 11 metres. Minus zero is written as zero, so both
     * sides of the equator and of the prime meridian share one key.
     */
    private function rounded(Point $point): string
    {
        return collect([$point->latitude, $point->longitude])
            ->map(fn (float $degrees): float => round($degrees, 4, PHP_ROUND_HALF_UP) ?: 0.0)
            ->map(fn (float $degrees): string => sprintf('%.4F', $degrees))
            ->implode(',');
    }
}
