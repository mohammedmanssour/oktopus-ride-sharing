<?php

use Modules\Cities\Http\Controllers\CitiesController;

Route::middleware('admin-panel')->group(function () {
    Route::post('cities', [CitiesController::class, 'store'])->name('cities.store');
});
