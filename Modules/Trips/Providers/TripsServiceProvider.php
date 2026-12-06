<?php

namespace Modules\Trips\Providers;

use Illuminate\Support\ServiceProvider;

class TripsServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Trips';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
