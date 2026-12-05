<?php

namespace Modules\Drivers\Providers;

use Illuminate\Support\ServiceProvider;

class DriversServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Drivers';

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
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
    }
}
