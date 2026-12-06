<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;
use Throwable;

/**
 * The maps provider failed or did not answer, so the journey cannot be measured now.
 */
class JourneyUnavailableException extends HTTPException
{
    public int $status = 503;

    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('The journey cannot be measured now. Try again.', previous: $previous);
    }
}
