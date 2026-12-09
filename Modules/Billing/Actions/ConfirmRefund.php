<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\Refund;

/**
 * Asks the payment provider to make the refund, and writes the answer: the provider's id on the refund, or
 * the refund is deleted after a clear refusal, because no money went back. With no final answer the refund
 * stays with no provider's id, and the error is reported and not thrown. A second call for the same refund
 * carries the same idempotency key, so the money moves once.
 */
class ConfirmRefund
{
    use AsFake,
        AsObject;

    public function handle(Refund $refund): Refund
    {
        try {
            $providerReferenceId = Billing::payments()->refund($refund);
        } catch (PaymentRefusedException) {
            $refund->delete();

            return $refund;
        } catch (PaymentProviderUnavailableException $exception) {
            report($exception);

            return $refund;
        }

        $refund->update(['provider_reference_id' => $providerReferenceId]);

        return $refund;
    }
}
