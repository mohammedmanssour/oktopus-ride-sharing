<?php

use Modules\Drivers\Http\Controllers\ApproveDriverApplicationController;

Route::middleware('admin-panel')->group(function () {
    Route::post('driver-applications/{driverApplication}/approve', ApproveDriverApplicationController::class)->name('driver-applications.approve');
});
