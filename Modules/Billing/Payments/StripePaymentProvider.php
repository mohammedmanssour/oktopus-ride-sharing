<?php

namespace Modules\Billing\Payments;

use Modules\Billing\Contracts\CustomersService;
use Modules\Billing\Contracts\PaymentMethodsService;
use Modules\Billing\Contracts\PaymentProvider;

/**
 * Stripe, through Laravel Cashier. Every call goes through `Cashier::stripe()`, which resolves the Stripe
 * client from the container, so a test can put a mock client there.
 */
class StripePaymentProvider implements PaymentProvider
{
    public function customers(): CustomersService
    {
        return new StripeCustomers;
    }

    public function paymentMethods(): PaymentMethodsService
    {
        return new StripePaymentMethods;
    }
}
