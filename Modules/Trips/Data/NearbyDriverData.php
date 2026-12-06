<?php

namespace Modules\Trips\Data;

use Modules\Users\Models\User;
use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A nearby driver of a trip and their straight-line distance to its pickup point, in whole metres.
 */
class NearbyDriverData
{
    use AsDTO;

    public User $driver;

    public int $distance_metres;
}
