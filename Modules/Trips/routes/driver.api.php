<?php

use Modules\Trips\Http\Controllers\Driver\TripsController;

Route::middleware(['driver-app', 'active-driver'])->group(function () {
    Route::get('trips/{trip}', [TripsController::class, 'show'])->whereNumber('trip')->name('trips.show');
});
