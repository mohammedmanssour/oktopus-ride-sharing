<?php

use Modules\Users\Http\Controllers\LoginController;
use Modules\Users\Http\Controllers\PasswordController;
use Modules\Users\Http\Controllers\RegistrationController;
use Modules\Users\Http\Controllers\SocialLoginController;
use Modules\Users\Http\Controllers\UsersController;

Route::get('login/{provider}', [SocialLoginController::class, 'show'])->name('login.google.show');
Route::get('login/{provider}/callback', [SocialLoginController::class, 'store'])->name('login.google.attempt');

Route::post('login', LoginController::class)->name('login.attempt');
Route::post('register', RegistrationController::class)->name('register');

Route::post('forgot-password', [PasswordController::class, 'store'])->name('forgot-password');
Route::post('reset-password', [PasswordController::class, 'update'])->name('reset-password');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [UsersController::class, 'show'])->name('me');
    Route::put('me', [UsersController::class, 'update'])->name('me.update');
});
