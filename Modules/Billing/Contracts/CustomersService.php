<?php

namespace Modules\Billing\Contracts;

use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;

/**
 * Riders' customers at the payment provider. Each method takes the billing profile, so the service holds no
 * rider between calls.
 */
interface CustomersService
{
    /**
     * Creates the profile's customer at the provider when it has none. A profile that has one stays as it is.
     *
     * @throws PaymentProviderUnavailableException
     */
    public function ensure(BillingProfile $profile): void;
}
