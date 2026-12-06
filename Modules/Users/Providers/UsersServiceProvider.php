<?php

namespace Modules\Users\Providers;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Modules\Users\Console\GrantAdminCommand;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Http\Middleware\RequireChannel;
use Modules\Users\Mixins\RequestMixin;
use Spatie\Permission\Middleware\RoleMiddleware;

class UsersServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Users';

    protected string $moduleNameLower = 'users';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        Password::defaults(function () {
            $rule = Password::min(8);

            return app()->isProduction()
                ? $rule->mixedCase()->numbers()->symbols()
                : $rule;
        });

        $this->registerCommands();
        $this->registerMiddlewareAliases();
        $this->registerAdminPanelMiddlewareGroup();
        $this->registerDriverAppMiddlewareGroup();
        $this->registerUserAppMiddlewareGroup();
        Request::mixin(new RequestMixin);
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
    }

    protected function registerCommands(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            GrantAdminCommand::class,
        ]);
    }

    protected function registerMiddlewareAliases(): void
    {
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('channel', RequireChannel::class);
        $router->aliasMiddleware('role', RoleMiddleware::class);
    }

    /**
     * Every admin route needs all three: a credential, issued for the admin panel, held by an admin.
     */
    protected function registerAdminPanelMiddlewareGroup(): void
    {
        $this->app->make(Router::class)->middlewareGroup(Channel::AdminPanel->value, [
            'auth:sanctum',
            'channel:'.Channel::AdminPanel->value,
            'role:'.Role::Admin->value.',sanctum',
        ]);
    }

    /**
     * Every driver-app route needs all three: a credential, issued for the driver app, held by a driver.
     */
    protected function registerDriverAppMiddlewareGroup(): void
    {
        $this->app->make(Router::class)->middlewareGroup(Channel::DriverApp->value, [
            'auth:sanctum',
            'channel:'.Channel::DriverApp->value,
            'role:'.Role::Driver->value.',sanctum',
        ]);
    }

    /**
     * A user-app route that a driver-app or admin-panel credential must not reach needs both: a credential,
     * issued for the user app. Every user is a rider, so no role. Most user-app routes need only `auth:sanctum` (ADR 0001).
     */
    protected function registerUserAppMiddlewareGroup(): void
    {
        $this->app->make(Router::class)->middlewareGroup(Channel::UserApp->value, [
            'auth:sanctum',
            'channel:'.Channel::UserApp->value,
        ]);
    }
}
