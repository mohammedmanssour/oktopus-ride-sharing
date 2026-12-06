<?php

namespace Modules\Trips\Events;

use Illuminate\Queue\SerializesModels;
use Modules\Trips\Models\Trip;

/**
 * A rider requested a trip: the trip is stored and requested.
 */
class TripRequested
{
    use SerializesModels;

    public function __construct(public readonly Trip $trip) {}
}
