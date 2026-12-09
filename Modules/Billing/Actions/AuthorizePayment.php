<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentAuthorizationRefusedException;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\Payment;

/**
 * Asks the payment provider to reserve the payment's amount, and writes the answer on the payment:
 * authorized, or failed after a clear refusal. With no final answer the payment is cancelled. Call it outside
 * a database transaction, because a rollback cannot undo money the provider reserved.
 */
class AuthorizePayment
{
    use AsFake,
        AsObject;

    /**
     * @return Payment the authorized payment
     *
     * @throws PaymentAuthorizationRefusedException on a clear refusal: the payment is failed
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the payment is cancelled
     */
    public function handle(Payment $payment): Payment
    {
        try {
            $providerReferenceId = Billing::payments()->authorize($payment);
        } catch (PaymentRefusedException $refusal) {
            $payment->update(['status' => PaymentStatus::Failed, 'provider_reference_id' => $refusal->providerReference]);

            throw new PaymentAuthorizationRefusedException;
        } catch (PaymentProviderUnavailableException $exception) {
            $payment->cancel();

            throw $exception;
        }

        $payment->update(['status' => PaymentStatus::Authorized, 'provider_reference_id' => $providerReferenceId]);

        return $payment;
    }
}
