<?php

use Modules\Drivers\Http\Controllers\DriverOnlineStatusesController;

Route::middleware(['driver-app', 'active-driver'])->group(function () {
    Route::post('online', [DriverOnlineStatusesController::class, 'store'])->name('online.store');
    Route::delete('online', [DriverOnlineStatusesController::class, 'destroy'])->name('online.destroy');
});
