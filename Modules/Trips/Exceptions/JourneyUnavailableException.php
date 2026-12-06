<?php

namespace Modules\Trips\Exceptions;

use Exception;
use Modules\Trips\Enums\JourneyFailure;
use Throwable;

/**
 * The maps provider gave no journey: it failed, did not answer in time, or answered something unexpected,
 * after every attempt. It never reaches the rider: the trip request falls back to the straight-line distance.
 *
 * The message never copies the previous exception's: a connection error names the URL, and an OSRM URL
 * holds the rider's coordinates.
 */
class JourneyUnavailableException extends Exception
{
    public function __construct(
        public readonly JourneyFailure $reason,
        public readonly int $attempts = 1,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        $status = $httpStatus ? " {$httpStatus}" : '';

        parent::__construct("The maps provider gave no journey: {$reason->value}{$status} after {$attempts} attempt(s).", previous: $previous);
    }
}
