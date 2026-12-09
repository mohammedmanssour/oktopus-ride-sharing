<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The payment provider refused the payment method the rider chose to pay an unpaid trip. The payment is
 * failed, and the trip stays unpaid.
 */
class TripPaymentRefusedException extends HTTPException
{
    public int $status = 422;

    public function __construct()
    {
        parent::__construct('Your payment method was refused. Try another payment method.');
    }
}
