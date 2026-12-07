<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * Billing says the rider may not request a trip: they have a completed trip with no succeeded payment.
 */
class UnpaidTripException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('You have an unpaid trip.');
    }
}
