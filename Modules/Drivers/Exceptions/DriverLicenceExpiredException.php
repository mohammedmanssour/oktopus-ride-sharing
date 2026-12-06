<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The licence on the driver profile expired before today, so the driver cannot work.
 */
class DriverLicenceExpiredException extends HTTPException
{
    public int $status = 403;

    public function __construct()
    {
        parent::__construct('Your licence has expired. Update your driver application to keep driving.');
    }
}
