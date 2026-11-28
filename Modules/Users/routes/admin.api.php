<?php

use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Http\Controllers\AdminLoginController;
use Modules\Users\Http\Controllers\GrantAdminController;

Route::post('login', AdminLoginController::class)->name('login.attempt');

Route::middleware(['auth:sanctum', 'channel:'.Channel::AdminPanel->value, 'role:'.Role::Admin->value.',sanctum'])
    ->group(function () {
        Route::put('users/{user}/roles/admin', GrantAdminController::class)->name('users.roles.admin.grant');
    });
