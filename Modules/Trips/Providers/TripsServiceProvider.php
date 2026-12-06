<?php

namespace Modules\Trips\Providers;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Maps\CachedMapsProvider;
use Modules\Trips\Maps\FakeMapsProvider;
use Modules\Trips\Maps\GoogleMapsProvider;
use Modules\Trips\Maps\OsrmMapsProvider;

class TripsServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Trips';

    protected string $moduleNameLower = 'trips';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->mergeConfigFrom(module_path($this->moduleName, 'config/config.php'), $this->moduleNameLower);
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        $this->app->bind(MapsProvider::class, function (): MapsProvider {
            $provider = (string) config('trips.maps.provider');

            return new CachedMapsProvider(
                $this->configuredMapsProvider($provider),
                $this->app->make(Repository::class),
                $provider,
                (int) config('trips.maps.cache_seconds'),
            );
        });
    }

    /**
     * The maps provider that `trips.maps.provider` names; the binding wraps it in the journey cache. An unknown
     * name, or OSRM without a base URL, fails at once. The fake comes from the container, so a test can put its
     * own fake behind the journey cache.
     */
    private function configuredMapsProvider(string $provider): MapsProvider
    {
        return match ($provider) {
            'osrm' => new OsrmMapsProvider($this->osrmBaseUrl(), ...$this->attemptSettings()),
            'google' => new GoogleMapsProvider((string) config('services.google_maps.key'), ...$this->attemptSettings()),
            'fake' => $this->app->make(FakeMapsProvider::class),
            default => throw new InvalidArgumentException("Unknown maps provider [{$provider}]."),
        };
    }

    /**
     * The timeout of each attempt and the number of retries, for a real provider.
     *
     * @return array{timeoutSeconds: int, retries: int}
     */
    private function attemptSettings(): array
    {
        return [
            'timeoutSeconds' => (int) config('trips.maps.timeout'),
            'retries' => (int) config('trips.maps.retries'),
        ];
    }

    /**
     * OSRM has no default server: the public demo server is not for production traffic.
     */
    private function osrmBaseUrl(): string
    {
        $baseUrl = config('services.osrm.base_url');

        if (! $baseUrl) {
            throw new InvalidArgumentException('The OSRM base URL is not set (OSRM_BASE_URL).');
        }

        return $baseUrl;
    }
}
