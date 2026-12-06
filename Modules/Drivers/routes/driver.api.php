<?php

use Modules\Drivers\Http\Controllers\DriverOnlineStatusesController;
use Modules\Drivers\Http\Controllers\DriverPositionsController;

Route::middleware(['driver-app', 'active-driver'])->group(function () {
    Route::post('online', [DriverOnlineStatusesController::class, 'store'])->name('online.store');
    Route::delete('online', [DriverOnlineStatusesController::class, 'destroy'])->name('online.destroy');
    Route::get('position', [DriverPositionsController::class, 'show'])->name('position.show');
    Route::put('position', [DriverPositionsController::class, 'update'])->name('position.update');
});
