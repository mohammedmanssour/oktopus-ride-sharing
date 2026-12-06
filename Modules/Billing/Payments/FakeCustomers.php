<?php

namespace Modules\Billing\Payments;

use Modules\Billing\Contracts\CustomersService;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;

/**
 * Riders' customers with no outside service: the fake keeps no customer, so `stripe_id` stays null.
 * A test makes the next call fail with fails().
 */
class FakeCustomers implements CustomersService
{
    private bool $fails = false;

    public function ensure(BillingProfile $profile): void
    {
        if ($this->fails) {
            $this->fails = false;

            throw new PaymentProviderUnavailableException;
        }
    }

    /**
     * The next call fails, as when the provider is down.
     */
    public function fails(): static
    {
        $this->fails = true;

        return $this;
    }
}
