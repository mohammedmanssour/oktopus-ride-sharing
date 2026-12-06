<?php

namespace Modules\Trips\Tests\Unit\Providers;

use InvalidArgumentException;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Maps\FakeMapsProvider;
use Modules\Trips\Maps\GoogleMapsProvider;
use Modules\Trips\Maps\OsrmMapsProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripsServiceProviderTest extends TestCase
{
    #[Test]
    public function tests_use_the_fake_maps_provider(): void
    {
        $this->assertInstanceOf(FakeMapsProvider::class, $this->app->make(MapsProvider::class));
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

        $this->assertInstanceOf($adapter, $this->app->make(MapsProvider::class));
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
