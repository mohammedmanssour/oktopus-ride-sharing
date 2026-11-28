<?php

namespace Modules\Shared\Providers;

use Illuminate\Support\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->register(MacrosServiceProvider::class);
    }
}
