<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The applicant's licence expired before today, so the application cannot be approved.
 */
class LicenceExpiredException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('The licence has expired. Reject the application instead.');
    }
}
