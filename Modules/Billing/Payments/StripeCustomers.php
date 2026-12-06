<?php

namespace Modules\Billing\Payments;

use Modules\Billing\Contracts\CustomersService;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;
use Stripe\Exception\ApiErrorException;

/**
 * Riders' customers at Stripe, through Cashier. Cashier saves the customer's id in `stripe_id`.
 */
class StripeCustomers implements CustomersService
{
    public function ensure(BillingProfile $profile): void
    {
        if ($profile->hasStripeId()) {
            return;
        }

        try {
            $profile->createAsStripeCustomer();
        } catch (ApiErrorException $exception) {
            throw new PaymentProviderUnavailableException($exception);
        }
    }
}
