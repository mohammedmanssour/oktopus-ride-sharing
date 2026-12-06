<?php

namespace Modules\Drivers\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Define the routes for the application.
     */
    public function map(): void
    {
        $this->mapApiRoutes();
        $this->mapAdminApiRoutes();
        $this->mapDriverApiRoutes();
    }

    /**
     * Define the user app's "api" routes, under /api.
     */
    protected function mapApiRoutes(): void
    {
        Route::middleware('api')->prefix('api')->group(module_path('Drivers', 'routes/api.php'));
    }

    /**
     * Define the admin panel's "api" routes, under /api/admin.
     */
    protected function mapAdminApiRoutes(): void
    {
        Route::middleware('api')
            ->prefix('api/admin')
            ->name('admin.')
            ->group(module_path('Drivers', 'routes/admin.api.php'));
    }

    /**
     * Define the driver app's "api" routes, under /api/driver.
     */
    protected function mapDriverApiRoutes(): void
    {
        Route::middleware('api')
            ->prefix('api/driver')
            ->name('driver.')
            ->group(module_path('Drivers', 'routes/driver.api.php'));
    }
}
