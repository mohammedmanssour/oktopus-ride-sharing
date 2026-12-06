<?php

namespace Modules\Drivers\Providers;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Modules\Drivers\Http\Middleware\EnsureActiveDriver;

class DriversServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Drivers';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));
        $this->registerMiddlewareAliases();
    }

    /**
     * `active-driver` lives here, not in the driver-app group, so Users does not depend on Drivers.
     */
    protected function registerMiddlewareAliases(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('active-driver', EnsureActiveDriver::class);
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
    }
}
