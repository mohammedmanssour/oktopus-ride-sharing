<?php

use Modules\Cities\Http\Controllers\CitiesController;

Route::middleware('admin-panel')->group(function () {
    Route::post('cities', [CitiesController::class, 'store'])->name('cities.store');
    Route::put('cities/{city}', [CitiesController::class, 'update'])->name('cities.update');
});
