<?php

namespace Modules\Drivers\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A position the driver sends: where they are now. The server sets the time.
 */
class DriverPositionData
{
    use AsDTO;

    public float $latitude;

    public float $longitude;
}
