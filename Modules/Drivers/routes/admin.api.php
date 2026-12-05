<?php

use Modules\Drivers\Http\Controllers\Admin\ApproveDriverApplicationController;
use Modules\Drivers\Http\Controllers\Admin\DriverApplicationsController;
use Modules\Drivers\Http\Controllers\Admin\RejectDriverApplicationController;

Route::middleware('admin-panel')->group(function () {
    Route::get('driver-applications', [DriverApplicationsController::class, 'index'])->name('driver-applications.index');
    Route::get('driver-applications/{driverApplication}', [DriverApplicationsController::class, 'show'])->name('driver-applications.show');
    Route::post('driver-applications/{driverApplication}/approve', ApproveDriverApplicationController::class)->name('driver-applications.approve');
    Route::post('driver-applications/{driverApplication}/reject', RejectDriverApplicationController::class)->name('driver-applications.reject');
});
