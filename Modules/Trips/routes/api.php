<?php

use Modules\Trips\Http\Controllers\TripCancellationsController;
use Modules\Trips\Http\Controllers\TripDriverPositionsController;
use Modules\Trips\Http\Controllers\TripsController;

/**
 * Trip routes check the user-app channel, so a driver-app or admin-panel credential cannot act as a rider (ADR 0001).
 */
Route::middleware('user-app')->group(function () {
    Route::get('trips', [TripsController::class, 'index'])->name('trips.index');
    Route::post('trips', [TripsController::class, 'store'])->name('trips.store');
    Route::get('trips/{trip}', [TripsController::class, 'show'])->whereNumber('trip')->name('trips.show');
    Route::post('trips/{trip}/cancellation', [TripCancellationsController::class, 'store'])->whereNumber('trip')->name('trips.cancellation.store');
    Route::get('trips/{trip}/driver-position', [TripDriverPositionsController::class, 'show'])->whereNumber('trip')->name('trips.driver-position.show');
});
