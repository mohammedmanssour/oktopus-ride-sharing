<?php

namespace Modules\Users\Providers;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Modules\Users\Console\GrantAdminCommand;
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
}
