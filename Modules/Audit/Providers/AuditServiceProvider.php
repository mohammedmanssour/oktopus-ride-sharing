<?php

namespace Modules\Audit\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * The audit log has no routes and no controllers: entries are only written, by the listener.
 */
class AuditServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Audit';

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
    }
}
