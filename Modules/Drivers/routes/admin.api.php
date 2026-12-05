<?php

use Modules\Drivers\Http\Controllers\Admin\DriverApplicationsController;

Route::middleware('admin-panel')->group(function () {
    Route::get('driver-applications', [DriverApplicationsController::class, 'index'])->name('driver-applications.index');
    Route::get('driver-applications/{driverApplication}', [DriverApplicationsController::class, 'show'])->name('driver-applications.show');
});
