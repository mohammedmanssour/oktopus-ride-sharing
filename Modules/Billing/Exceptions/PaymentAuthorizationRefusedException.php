<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The payment provider refused to reserve the estimate on the rider's card, so the driver cannot accept
 * the trip.
 */
class PaymentAuthorizationRefusedException extends HTTPException
{
    public int $status = 422;

    public function __construct()
    {
        parent::__construct("The rider's payment method was refused. You cannot accept this trip.");
    }
}
