<?php

namespace Modules\Trips\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A journey: the road distance and the predicted duration a maps provider gives between two points.
 */
class JourneyData
{
    use AsDTO;

    public int $metres;

    public int $seconds;
}
