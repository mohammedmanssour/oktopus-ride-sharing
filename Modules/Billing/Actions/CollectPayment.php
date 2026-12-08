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
 * Asks the payment provider to take the payment's amount, and writes the answer on the payment: succeeded,
 * or failed after a clear refusal. With no final answer the payment stays pending, and the error is reported
 * and not thrown. A second call for the same payment carries the same idempotency key, so the money moves
 * once.
 */
class CollectPayment
{
    use AsFake,
        AsObject;

    public function handle(Payment $payment): Payment
    {
        try {
            $providerReferenceId = Billing::payments()->pay($payment);
        } catch (PaymentRefusedException $refusal) {
            $payment->update(['status' => PaymentStatus::Failed, 'provider_reference_id' => $refusal->providerReference]);

            return $payment;
        } catch (PaymentProviderUnavailableException $exception) {
            report($exception);

            return $payment;
        }

        $payment->update(['status' => PaymentStatus::Succeeded, 'provider_reference_id' => $providerReferenceId]);

        return $payment;
    }
}
