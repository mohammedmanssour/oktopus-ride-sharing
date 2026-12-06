<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * A busy driver has a trip, so they cannot go online or offline: the trip ends the busy status.
 */
class DriverBusyException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('You are on a trip. Your status changes when the trip ends.');
    }
}
