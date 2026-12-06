<?php

namespace Modules\Trips\Events;

use Illuminate\Queue\SerializesModels;
use Modules\Trips\Models\Trip;

/**
 * The search for drivers of a requested trip is over, and no driver accepted the trip.
 */
class NoDriverAcceptedTrip
{
    use SerializesModels;

    public function __construct(public readonly Trip $trip) {}
}
