<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The driver of an open trip cannot request a trip as a rider, so a user is never in two open trips at once.
 */
class OpenTripAsDriverException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('You have an open trip as a driver.');
    }
}
