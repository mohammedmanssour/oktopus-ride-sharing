<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentAuthorizationRefusedException;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\Payment;
use Modules\Trips\Models\Trip;

/**
 * Reserves the trip's estimate on the rider's default payment method, when a driver accepts the trip.
 *
 * The payment is written first, as pending. Then the request goes to the payment provider, and the caller
 * waits for the answer: the match needs it now. Call it outside a database transaction, because a rollback
 * cannot undo money the provider reserved. The answer goes on the payment: authorized, or failed after a clear
 * refusal. With no final answer the payment stays pending.
 */
class AuthorizeTrip
{
    use AsFake,
        AsObject;

    /**
     * @return Payment the authorized payment
     *
     * @throws PaymentMethodRequiredException when the rider has no default payment method
     * @throws PaymentAuthorizationRefusedException on a clear refusal: the payment is failed
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the payment stays pending
     */
    public function handle(Trip $trip): Payment
    {
        $billingProfile = $trip->rider->billingProfile;

        if (! $billingProfile?->defaultPaymentMethod) {
            throw new PaymentMethodRequiredException;
        }

        $payment = $trip->payments()->create([
            'billing_profile_id' => $billingProfile->id,
            'payment_method_id' => $billingProfile->default_payment_method_id,
            'currency' => $trip->currency,
            'amount' => $trip->estimate,
            'status' => PaymentStatus::Pending,
        ]);

        try {
            $providerReferenceId = Billing::payments()->authorize($payment);
        } catch (PaymentRefusedException $refusal) {
            $payment->update(['status' => PaymentStatus::Failed, 'provider_reference_id' => $refusal->providerReference]);

            throw new PaymentAuthorizationRefusedException;
        }

        $payment->update(['status' => PaymentStatus::Authorized, 'provider_reference_id' => $providerReferenceId]);

        return $payment;
    }
}
