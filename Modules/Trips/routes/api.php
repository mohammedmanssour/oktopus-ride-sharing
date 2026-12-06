<?php

use Modules\Trips\Http\Controllers\TripsController;

/**
 * Trip routes check the user-app channel, so a driver-app or admin-panel credential cannot act as a rider (ADR 0001).
 */
Route::middleware('user-app')->group(function () {
    Route::post('trips', [TripsController::class, 'store'])->name('trips.store');
    Route::get('trips/{trip}', [TripsController::class, 'show'])->whereNumber('trip')->name('trips.show');
});
