<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * Another pending or approved application has this licence number. Says nothing about that application.
 */
class LicenceInUseException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('This licence number is already in use.');
    }
}
