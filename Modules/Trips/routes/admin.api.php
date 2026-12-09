<?php

use Modules\Trips\Http\Controllers\Admin\TripsController;

Route::middleware('admin-panel')->group(function () {
    Route::get('trips/{trip}', [TripsController::class, 'show'])->whereNumber('trip')->name('trips.show');
});
