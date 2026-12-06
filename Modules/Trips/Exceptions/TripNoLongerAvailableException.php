<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The trip was requested at the driver's check, but another driver matched it, or the app cancelled it,
 * before the driver's match wrote it: the driver lost the race.
 */
class TripNoLongerAvailableException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('This trip is no longer available.');
    }
}
