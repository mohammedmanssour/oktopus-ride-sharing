<?php

namespace Modules\Billing\Concerns;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Billing\Actions\CreateBillingProfile;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;

/**
 * The rider's billing profile. A user has none until they add their first payment method.
 *
 * @property-read ?BillingProfile $billingProfile null until the user gets a profile
 */
trait HasBillingProfiles
{
    /**
     * @return HasOne<BillingProfile, $this>
     */
    public function billingProfile(): HasOne
    {
        return $this->hasOne(BillingProfile::class);
    }

    /**
     * The rider's billing profile. A rider with none gets one from CreateBillingProfile, which also creates the
     * customer at the payment provider.
     *
     * @throws PaymentProviderUnavailableException when the rider has no profile and the customer cannot be created
     */
    public function getBillingProfile(): BillingProfile
    {
        return $this->billingProfile ?? CreateBillingProfile::make()->handle($this);
    }

    /**
     * Whether the rider has a default payment method. A rider with no billing profile gets one first. It reads
     * the loaded relation: call `load('billingProfile')` first when the profile may have changed.
     *
     * @throws PaymentProviderUnavailableException when the rider has no profile and the customer cannot be created
     */
    public function hasDefaultPaymentMethod(): bool
    {
        return $this->getBillingProfile()->hasDefaultPaymentMethodId();
    }
}
