<?php

use Modules\Billing\Http\Controllers\PaymentMethodsController;
use Modules\Billing\Http\Controllers\TripPaymentsController;

/**
 * Payment method routes and the trip payment route check the user-app channel, so a driver-app or admin-panel credential cannot act as a rider (ADR 0001).
 * Stripe's webhook route is Cashier's own (`/stripe/webhook`), not one of these.
 */
Route::middleware('user-app')->group(function () {
    Route::get('payment-methods', [PaymentMethodsController::class, 'index'])->name('payment-methods.index');
    Route::post('payment-methods', [PaymentMethodsController::class, 'store'])->name('payment-methods.store');
    Route::put('payment-methods/{paymentMethod}', [PaymentMethodsController::class, 'update'])->whereNumber('paymentMethod')->name('payment-methods.update');
    Route::delete('payment-methods/{paymentMethod}', [PaymentMethodsController::class, 'destroy'])->whereNumber('paymentMethod')->name('payment-methods.destroy');
    Route::post('trips/{trip}/payments', [TripPaymentsController::class, 'store'])->whereNumber('trip')->name('trips.payments.store');
});
