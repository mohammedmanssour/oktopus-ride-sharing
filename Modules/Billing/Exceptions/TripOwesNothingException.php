<?php

namespace Modules\Billing\Exceptions;

use LogicException;
use Modules\Trips\Models\Trip;

/**
 * A trip that owes nothing was charged: it has no final fare, or it is fully paid. It is a defect in the
 * caller, not a rider's mistake.
 */
class TripOwesNothingException extends LogicException
{
    public function __construct(Trip $trip)
    {
        parent::__construct("Trip {$trip->id} owes nothing: it has no final fare, or it is fully paid.");
    }
}
