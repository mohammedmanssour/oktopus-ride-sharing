<?php

namespace Modules\Trips\Tests\Unit\Providers;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use Modules\Shared\Support\Point;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Modules\Trips\Maps\CachedMapsProvider;
use Modules\Trips\Maps\FakeMapsProvider;
use Modules\Trips\Maps\GoogleMapsProvider;
use Modules\Trips\Maps\OsrmMapsProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripsServiceProviderTest extends TestCase
{
    #[Test]
    public function tests_use_the_fake_maps_provider_behind_the_journey_cache(): void
    {
        $maps = $this->app->make(MapsProvider::class);

        $this->assertInstanceOf(CachedMapsProvider::class, $maps);
        $this->assertInstanceOf(FakeMapsProvider::class, $maps->provider);
    }

    #[Test]
    public function osrm_is_the_maps_provider_when_maps_provider_is_not_set(): void
    {
        $saved = [$_ENV['MAPS_PROVIDER'] ?? null, $_SERVER['MAPS_PROVIDER'] ?? null, getenv('MAPS_PROVIDER')];
        unset($_ENV['MAPS_PROVIDER'], $_SERVER['MAPS_PROVIDER']);
        putenv('MAPS_PROVIDER');

        try {
            $config = require module_path('Trips', 'config/config.php');
        } finally {
            [$_ENV['MAPS_PROVIDER'], $_SERVER['MAPS_PROVIDER']] = [$saved[0], $saved[1]];
            putenv('MAPS_PROVIDER='.$saved[2]);
        }

        $this->assertSame('osrm', $config['maps']['provider']);
    }

    /**
     * @param  class-string<MapsProvider>  $adapter
     */
    #[Test]
    #[TestWith(['osrm', OsrmMapsProvider::class])]
    #[TestWith(['google', GoogleMapsProvider::class])]
    #[TestWith(['fake', FakeMapsProvider::class])]
    public function the_configured_provider_is_the_maps_provider(string $provider, string $adapter): void
    {
        config(['trips.maps.provider' => $provider, 'services.osrm.base_url' => 'https://osrm.test']);

        $maps = $this->app->make(MapsProvider::class);

        $this->assertInstanceOf(CachedMapsProvider::class, $maps);
        $this->assertInstanceOf($adapter, $maps->provider);
    }

    #[Test]
    public function the_journey_cache_keeps_a_journey_for_300_seconds_by_default(): void
    {
        $config = require module_path('Trips', 'config/config.php');

        $this->assertSame(300, $config['maps']['cache_seconds']);
    }

    #[Test]
    public function the_journey_cache_uses_the_configured_lifetime(): void
    {
        $fake = $this->app->instance(FakeMapsProvider::class, new FakeMapsProvider);
        $pickup = Point::fromArray(['latitude' => 25.2048, 'longitude' => 55.2708]);
        $dropoff = Point::fromArray(['latitude' => 25.2144, 'longitude' => 55.2796]);

        config(['trips.maps.cache_seconds' => 60]);
        $this->app->make(MapsProvider::class)->journey($pickup, $dropoff);
        $this->travel(59)->seconds();
        $this->app->make(MapsProvider::class)->journey($pickup, $dropoff);
        $fake->assertCalledTimes(1);

        config(['trips.maps.cache_seconds' => 0]);
        $this->app->make(MapsProvider::class)->journey($pickup, $dropoff);
        $this->app->make(MapsProvider::class)->journey($pickup, $dropoff);
        $fake->assertCalledTimes(3);
    }

    #[Test]
    #[TestWith(['osrm'])]
    #[TestWith(['google'])]
    public function a_real_provider_waits_for_the_configured_timeout_and_retries_as_configured(string $provider): void
    {
        config(['trips.maps.provider' => $provider, 'services.osrm.base_url' => 'https://osrm.test', 'trips.maps.timeout' => 5, 'trips.maps.retries' => 3]);
        Http::preventStrayRequests();
        Sleep::fake();
        $timeouts = [];
        Http::fake(['*' => function (Request $request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return Http::response('Unavailable', 503);
        }]);

        try {
            $this->app->make(MapsProvider::class)->journey(
                Point::fromArray(['latitude' => 25.2048, 'longitude' => 55.2708]),
                Point::fromArray(['latitude' => 25.2144, 'longitude' => 55.2796]),
            );
        } catch (JourneyUnavailableException) {
        }

        $this->assertSame([5, 5, 5, 5], $timeouts);
    }

    #[Test]
    public function the_maps_timeout_is_2_seconds_and_the_retries_1_by_default(): void
    {
        $config = require module_path('Trips', 'config/config.php');

        $this->assertSame(2, $config['maps']['timeout']);
        $this->assertSame(1, $config['maps']['retries']);
    }

    #[Test]
    public function osrm_without_a_base_url_fails_loudly(): void
    {
        config(['trips.maps.provider' => 'osrm', 'services.osrm.base_url' => null]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The OSRM base URL is not set (OSRM_BASE_URL).');

        $this->app->make(MapsProvider::class);
    }

    #[Test]
    public function an_unknown_provider_fails_loudly(): void
    {
        config(['trips.maps.provider' => 'mapbox']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown maps provider [mapbox].');

        $this->app->make(MapsProvider::class);
    }
}
