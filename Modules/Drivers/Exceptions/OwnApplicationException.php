<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The admin is the applicant: nobody decides their own application.
 */
class OwnApplicationException extends HTTPException
{
    public int $status = 403;

    public function __construct()
    {
        parent::__construct('You cannot decide your own driver application.');
    }
}
