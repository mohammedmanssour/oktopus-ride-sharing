<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The rider asked to pay a trip that owes nothing: it is not completed, or it is fully paid.
 */
class TripPaidException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('This trip has nothing to pay.');
    }
}
