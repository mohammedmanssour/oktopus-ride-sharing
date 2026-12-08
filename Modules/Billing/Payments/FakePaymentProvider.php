<?php

namespace Modules\Billing\Payments;

use Modules\Billing\Contracts\PaymentProvider;

/**
 * A payment provider for tests and local development; it calls no outside service. A test sets what its
 * sub-services answer through them: `$fake->paymentMethods()->fails()`.
 */
class FakePaymentProvider implements PaymentProvider
{
    private readonly FakeCustomers $customers;

    private readonly FakePaymentMethods $paymentMethods;

    private readonly FakePayments $payments;

    public function __construct()
    {
        $this->customers = new FakeCustomers;
        $this->paymentMethods = new FakePaymentMethods;
        $this->payments = new FakePayments;
    }

    public function customers(): FakeCustomers
    {
        return $this->customers;
    }

    public function paymentMethods(): FakePaymentMethods
    {
        return $this->paymentMethods;
    }

    public function payments(): FakePayments
    {
        return $this->payments;
    }
}
