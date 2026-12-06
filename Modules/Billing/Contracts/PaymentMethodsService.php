<?php

namespace Modules\Billing\Contracts;

use Modules\Billing\Data\PaymentMethodSetupData;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;

/**
 * Riders' cards at the payment provider. Each method takes the billing profile, so the service holds no
 * rider between calls. A failure of the provider throws PaymentProviderUnavailableException (503).
 */
interface PaymentMethodsService
{
    /**
     * Starts a setup for a new card, for the profile's customer at the provider. The customer must exist:
     * see CustomersService::ensure().
     *
     * @throws PaymentProviderUnavailableException
     */
    public function startSetup(BillingProfile $profile): PaymentMethodSetupData;

    /**
     * Makes the card the customer's default at the provider, and fills Cashier's `pm_type` and
     * `pm_last_four` on the profile. It does not save `default_payment_method_id`.
     *
     * @throws PaymentProviderUnavailableException
     */
    public function makeDefault(BillingProfile $profile, PaymentMethod $paymentMethod): void;

    /**
     * Unlinks the card from the customer at the provider, so nobody can charge it. A card the provider no
     * longer knows counts as detached.
     *
     * @throws PaymentProviderUnavailableException
     */
    public function detach(BillingProfile $profile, PaymentMethod $paymentMethod): void;
}
