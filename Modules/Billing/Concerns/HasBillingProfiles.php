<?php

namespace Modules\Billing\Concerns;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Billing\Models\BillingProfile;

/**
 * The rider's billing profile. A user has none until they add their first payment method.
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
     * Whether the rider has a billing profile with a default payment method. It reads the loaded relation:
     * call `load('billingProfile')` first when the profile may have changed.
     */
    public function hasDefaultPaymentMethod(): bool
    {
        return (bool) $this->billingProfile?->hasDefaultPaymentMethodId();
    }
}
