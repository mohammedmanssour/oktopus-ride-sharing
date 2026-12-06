<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The rider already has an open trip: requested, matched, en route or in progress.
 */
class OpenTripExistsException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('You already have an open trip.');
    }
}
