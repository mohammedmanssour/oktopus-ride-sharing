<?php

namespace Modules\Billing\Exceptions;

use LogicException;
use Modules\Billing\Models\Payment;

/**
 * A payment that is not authorized was released. It is a defect in the caller, not a rider's mistake: only an
 * authorized payment has money to give back.
 */
class PaymentNotAuthorizedException extends LogicException
{
    public function __construct(Payment $payment)
    {
        parent::__construct("Payment {$payment->id} is {$payment->status->value}, not authorized: there is nothing to release.");
    }
}
