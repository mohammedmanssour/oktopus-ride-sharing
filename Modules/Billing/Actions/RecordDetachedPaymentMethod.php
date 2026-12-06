<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\PaymentMethod;

/**
 * The payment provider detached a card: Stripe's `payment_method.detached` webhook. The rider's own removal
 * already soft-deleted it, so this matters for a detach the app did not start, such as one from the Stripe
 * dashboard.
 *
 * When the card was the default, the newest card left becomes the default, before the card is removed: a
 * provider failure then leaves everything as it was, and Stripe sends the event again. With no card left,
 * the rider has no default. A card already removed, or unknown, changes nothing.
 */
class RecordDetachedPaymentMethod
{
    use AsFake,
        AsObject;

    /**
     * @throws PaymentProviderUnavailableException when the next card cannot become the default at the provider
     */
    public function handle(string $providerReference): void
    {
        $paymentMethod = PaymentMethod::query()->where('provider_reference', $providerReference)->first();

        if (! $paymentMethod) {
            return;
        }

        if ($paymentMethod->isDefault()) {
            $this->replaceDefault($paymentMethod);
        }

        $paymentMethod->delete();
    }

    private function replaceDefault(PaymentMethod $paymentMethod): void
    {
        $profile = $paymentMethod->billingProfile;
        $next = $profile->paymentMethods->where('id', '!=', $paymentMethod->id)->sortByDesc('id')->first();

        if ($next) {
            MakeDefaultPaymentMethod::make()->handle($next);

            return;
        }

        $profile->default_payment_method_id = null;
        $profile->pm_type = null;
        $profile->pm_last_four = null;
        $profile->save();
    }
}
