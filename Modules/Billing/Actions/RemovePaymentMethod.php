<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\DefaultPaymentMethodRemovalException;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\PaymentMethod;

/**
 * A rider removes a card that is not their default (open point 11). The provider detaches it first, so
 * nobody can charge it; then the row is soft-deleted. When the provider fails, nothing changes.
 */
class RemovePaymentMethod
{
    use AsFake,
        AsObject;

    /**
     * @throws DefaultPaymentMethodRemovalException
     * @throws PaymentProviderUnavailableException
     */
    public function handle(PaymentMethod $paymentMethod): void
    {
        if ($paymentMethod->isDefault()) {
            throw new DefaultPaymentMethodRemovalException;
        }

        Billing::paymentMethods()->detach($paymentMethod->billingProfile, $paymentMethod);

        $paymentMethod->delete();
    }
}
