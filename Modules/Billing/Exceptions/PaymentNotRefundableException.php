<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * A refund was asked for a payment that took no money: only a succeeded payment has money to give back.
 */
class PaymentNotRefundableException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('Only a succeeded payment can be refunded.');
    }
}
