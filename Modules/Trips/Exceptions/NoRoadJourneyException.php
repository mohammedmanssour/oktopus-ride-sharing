<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The maps provider answered that no road joins the pickup point and the drop-off point.
 */
class NoRoadJourneyException extends HTTPException
{
    public int $status = 422;

    public function __construct()
    {
        parent::__construct('No road joins the pickup point and the drop-off point.');
    }
}
