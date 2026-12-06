<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;
use Modules\Trips\Enums\TripStatus;

/**
 * The trip's driver asked for a move that TripStatus::canMoveTo() forbids from the trip's status, or a
 * parallel move changed the trip first, such as a second completion.
 */
class TripMoveNotAllowedException extends HTTPException
{
    public int $status = 409;

    public function __construct(TripStatus $target)
    {
        parent::__construct("This trip cannot move to {$target->label()} now.");
    }
}
