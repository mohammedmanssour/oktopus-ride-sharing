<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Data\PaymentMethodData;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;

/**
 * Saves a card the payment provider attached to the rider's customer. Stripe's `payment_method.attached`
 * webhook calls it, and so does the fake provider when it starts a setup.
 *
 * It is safe to run twice: the row is found by its provider reference. A removed card stays removed, so a
 * late copy of the event never brings it back. The rider's first card becomes their default.
 */
class SavePaymentMethod
{
    use AsFake,
        AsObject;

    /**
     * @throws PaymentProviderUnavailableException when the first card cannot become the default at the provider
     */
    public function handle(BillingProfile $profile, PaymentMethodData $data): PaymentMethod
    {
        $removed = PaymentMethod::onlyTrashed()->where('provider_reference', $data->provider_reference)->first();

        if ($removed) {
            return $removed;
        }

        $paymentMethod = PaymentMethod::query()->updateOrCreate(
            ['provider_reference' => $data->provider_reference],
            ['billing_profile_id' => $profile->id, ...$data->toArray()],
        )->setRelation('billingProfile', $profile);

        if (! $profile->hasDefaultPaymentMethodId()) {
            MakeDefaultPaymentMethod::make()->handle($paymentMethod);
        }

        return $paymentMethod;
    }
}
