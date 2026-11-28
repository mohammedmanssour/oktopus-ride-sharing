<?php

use Modules\Users\Http\Controllers\AdminLoginController;
use Modules\Users\Http\Controllers\GrantAdminController;

Route::post('login', AdminLoginController::class)->name('login.attempt');

Route::middleware('admin-panel')->group(function () {
    Route::put('users/{user}/roles/admin', GrantAdminController::class)->name('users.roles.admin.grant');
});
