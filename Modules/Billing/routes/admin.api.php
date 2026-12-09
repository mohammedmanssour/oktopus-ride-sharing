<?php

use Modules\Billing\Http\Controllers\Admin\PaymentRefundsController;

Route::middleware('admin-panel')->group(function () {
    Route::post('payments/{payment}/refunds', [PaymentRefundsController::class, 'store'])->whereNumber('payment')->name('payments.refunds.store');
});
