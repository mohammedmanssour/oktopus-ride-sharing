<?php

namespace Modules\Billing\Contracts;

/**
 * The outside service that keeps riders' cards and moves money (ADR 0008). Code reaches it through the
 * `Billing` facade, one sub-service for each job: `Billing::customers()`, `Billing::paymentMethods()`.
 */
interface PaymentProvider
{
    public function customers(): CustomersService;

    public function paymentMethods(): PaymentMethodsService;
}
