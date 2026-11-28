<?php

namespace Modules\Cities\Providers;

use Illuminate\Support\ServiceProvider;

class CitiesServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Cities';

    protected string $moduleNameLower = 'cities';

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
        $this->app->register(RouteServiceProvider::class);
    }
}
