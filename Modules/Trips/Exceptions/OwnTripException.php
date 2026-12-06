<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * A user with both roles cannot accept, as a driver, the trip they requested as a rider.
 */
class OwnTripException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('You cannot accept your own trip.');
    }
}
