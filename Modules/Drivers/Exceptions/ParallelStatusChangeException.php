<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * Another change of the same driver's status was saved at the same time, so this one was not.
 */
class ParallelStatusChangeException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('Your status changed at the same time. Try again.');
    }
}
