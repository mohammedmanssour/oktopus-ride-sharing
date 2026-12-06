<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\PaymentMethod;

/**
 * Makes a card the rider's default payment method: the one the app charges (open point 7).
 *
 * The provider changes first, then the billing profile. When the provider fails, nothing changes. When the
 * two disagree, the billing profile wins. The current default stays as it is, with no provider call.
 */
class MakeDefaultPaymentMethod
{
    use AsFake,
        AsObject;

    /**
     * @throws PaymentProviderUnavailableException
     */
    public function handle(PaymentMethod $paymentMethod): PaymentMethod
    {
        $profile = $paymentMethod->billingProfile;

        if ($paymentMethod->isDefault()) {
            return $paymentMethod;
        }

        Billing::paymentMethods()->makeDefault($profile, $paymentMethod);

        $profile->default_payment_method_id = $paymentMethod->id;
        $profile->save();

        return $paymentMethod;
    }
}
