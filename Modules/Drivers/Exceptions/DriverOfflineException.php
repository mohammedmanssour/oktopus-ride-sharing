<?php

namespace Modules\Drivers\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * An offline driver is not working, so the service stores no position for them.
 */
class DriverOfflineException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('You are offline. Go online to send your position.');
    }
}
