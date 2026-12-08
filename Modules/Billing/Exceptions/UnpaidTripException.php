<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The rider has a completed trip that is not fully paid, so they may not request a new trip.
 */
class UnpaidTripException extends HTTPException
{
    public int $status = 422;

    public function __construct()
    {
        parent::__construct('Pay for your last trip before you request a new trip.');
    }
}
