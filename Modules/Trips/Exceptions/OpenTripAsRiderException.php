<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * A driver with an open trip as a rider cannot accept a trip, so they are never in two trips at once.
 */
class OpenTripAsRiderException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('You have an open trip as a rider.');
    }
}
