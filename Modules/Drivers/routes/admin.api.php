<?php

use Modules\Drivers\Http\Controllers\Admin\DriverApplicationApprovalsController;
use Modules\Drivers\Http\Controllers\Admin\DriverApplicationRejectionsController;
use Modules\Drivers\Http\Controllers\Admin\DriverApplicationsController;

Route::middleware('admin-panel')->group(function () {
    Route::get('driver-applications', [DriverApplicationsController::class, 'index'])->name('driver-applications.index');
    Route::get('driver-applications/{driverApplication}', [DriverApplicationsController::class, 'show'])->name('driver-applications.show');
    Route::post('driver-applications/{driverApplication}/approvals', [DriverApplicationApprovalsController::class, 'store'])->name('driver-applications.approvals.store');
    Route::post('driver-applications/{driverApplication}/rejections', [DriverApplicationRejectionsController::class, 'store'])->name('driver-applications.rejections.store');
});
