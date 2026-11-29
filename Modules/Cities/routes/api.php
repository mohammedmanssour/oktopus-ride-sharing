<?php

use Modules\Cities\Http\Controllers\CitiesController;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('cities', [CitiesController::class, 'index'])->name('cities.index');
    Route::get('cities/{city}', [CitiesController::class, 'show'])->name('cities.show');
});
