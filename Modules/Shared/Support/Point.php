<?php

namespace Modules\Shared\Support;

use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A point on the Earth, in degrees.
 */
class Point
{
    use AsDTO;

    public float $latitude;

    public float $longitude;
}
