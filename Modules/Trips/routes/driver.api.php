<?php

use Modules\Trips\Http\Controllers\Driver\TripCancellationsController;
use Modules\Trips\Http\Controllers\Driver\TripCompletionsController;
use Modules\Trips\Http\Controllers\Driver\TripDeparturesController;
use Modules\Trips\Http\Controllers\Driver\TripMatchesController;
use Modules\Trips\Http\Controllers\Driver\TripPickupsController;
use Modules\Trips\Http\Controllers\Driver\TripsController;

Route::middleware(['driver-app', 'active-driver'])->group(function () {
    Route::get('trips/{trip}', [TripsController::class, 'show'])->whereNumber('trip')->name('trips.show');
    Route::post('trips/{trip}/match', [TripMatchesController::class, 'store'])->whereNumber('trip')->name('trips.match.store');
});

/**
 * The moves of a trip the driver already has, and its cancel: no active-driver, so a licence that expires during a trip
 * does not leave the trip open and the driver busy. The list of the driver's trips is here too: a driver whose licence
 * expired still reads their past trips.
 */
Route::middleware('driver-app')->group(function () {
    Route::get('trips', [TripsController::class, 'index'])->name('trips.index');
    Route::post('trips/{trip}/departure', [TripDeparturesController::class, 'store'])->whereNumber('trip')->name('trips.departure.store');
    Route::post('trips/{trip}/pickup', [TripPickupsController::class, 'store'])->whereNumber('trip')->name('trips.pickup.store');
    Route::post('trips/{trip}/completion', [TripCompletionsController::class, 'store'])->whereNumber('trip')->name('trips.completion.store');
    Route::post('trips/{trip}/cancellation', [TripCancellationsController::class, 'store'])->whereNumber('trip')->name('trips.cancellation.store');
});
