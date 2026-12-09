<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\Payment;

/**
 * Asks the payment provider to give an authorized amount back to the rider, and marks the payment released.
 * Only an authorized payment is cancelled: for any other status it changes nothing and makes no request.
 * When the provider refuses, or gives no final answer, the payment stays authorized, and the error is reported
 * and not thrown. A second call for the same payment carries the same idempotency key.
 */
class CancelPayment
{
    use AsFake,
        AsObject;

    public function handle(Payment $payment): Payment
    {
        if ($payment->status !== PaymentStatus::Authorized) {
            return $payment;
        }

        try {
            Billing::payments()->cancel($payment);
        } catch (PaymentRefusedException|PaymentProviderUnavailableException $exception) {
            report($exception);

            return $payment;
        }

        $payment->update(['status' => PaymentStatus::Released]);

        return $payment;
    }
}
