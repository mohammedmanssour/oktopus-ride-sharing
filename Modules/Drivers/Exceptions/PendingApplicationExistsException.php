<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The user already has a pending driver application.
 */
class PendingApplicationExistsException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('You already have a pending driver application.');
    }
}
