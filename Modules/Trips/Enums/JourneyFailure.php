<?php

namespace Modules\Trips\Enums;

/**
 * Why the maps provider gave no journey. The fallback log names it.
 */
enum JourneyFailure: string
{
    case Timeout = 'timeout';
    case Connection = 'connection';
    case HttpStatus = 'http_status';
    case UnexpectedAnswer = 'unexpected_answer';
}
