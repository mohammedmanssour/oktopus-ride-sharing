<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The driver application is not pending: it was already approved or rejected.
 */
class ApplicationNotPendingException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('The driver application is already decided.');
    }
}
