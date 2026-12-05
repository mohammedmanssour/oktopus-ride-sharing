<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The user already has an approved driver application.
 */
class AlreadyApprovedException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('Your driver application is already approved.');
    }
}
