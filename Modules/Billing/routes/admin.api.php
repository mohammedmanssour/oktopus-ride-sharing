<?php

use Modules\Billing\Http\Controllers\Admin\PaymentRefundsController;
use Modules\Billing\Http\Controllers\Admin\RefundConfirmationsController;

Route::middleware('admin-panel')->group(function () {
    Route::post('payments/{payment}/refunds', [PaymentRefundsController::class, 'store'])->whereNumber('payment')->name('payments.refunds.store');
    Route::post('refunds/{refund}/confirmation', [RefundConfirmationsController::class, 'store'])->whereNumber('refund')->name('refunds.confirmation.store');
});
