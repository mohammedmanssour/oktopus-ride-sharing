<?php

namespace Modules\Trips\Events;

use Illuminate\Queue\SerializesModels;
use Modules\Trips\Models\Trip;

/**
 * The driver completed a trip. The trip is completed, with its final fare.
 */
class TripCompleted
{
    use SerializesModels;

    public function __construct(public readonly Trip $trip) {}
}
