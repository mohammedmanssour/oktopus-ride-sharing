<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;
use Modules\Trips\Models\Trip;

/**
 * The trip's distance (by road, or in a straight line during the fallback) is outside Trip::MinimumDistanceMetres to Trip::MaximumDistanceMetres.
 */
class TripDistanceOutOfRangeException extends HTTPException
{
    public int $status = 422;

    public function __construct()
    {
        parent::__construct(sprintf(
            'The trip must be from %d metres to %d kilometres.',
            Trip::MinimumDistanceMetres,
            Trip::MaximumDistanceMetres / 1000,
        ));
    }
}
