<?php

use Modules\Users\Http\Controllers\DriverLoginController;

Route::post('login', DriverLoginController::class)->name('login.attempt');
