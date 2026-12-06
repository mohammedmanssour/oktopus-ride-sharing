<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The user has no driver profile: no approved driver application.
 */
class NoDriverProfileException extends HTTPException
{
    public int $status = 403;

    public function __construct()
    {
        parent::__construct('You have no approved driver application.');
    }
}
