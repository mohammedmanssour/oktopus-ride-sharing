<?php

namespace Modules\Trips\Data;

use Modules\Shared\Support\Point;
use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * What a rider sends to request a trip. The city chooses the tariff only: the points may lie outside it.
 */
class TripRequestData
{
    use AsDTO;

    public int $city_id;

    public Point $pickup;

    public Point $dropoff;
}
