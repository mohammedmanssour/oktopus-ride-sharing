<?php

use Modules\Drivers\Http\Controllers\DriverApplicationsController;

Route::middleware('auth:sanctum')->group(function () {
    Route::post('driver-application', [DriverApplicationsController::class, 'store'])->name('driver-application.store');
    Route::get('driver-application', [DriverApplicationsController::class, 'show'])->name('driver-application.show');
});
