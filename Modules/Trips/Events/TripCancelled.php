<?php

namespace Modules\Trips\Events;

use Illuminate\Queue\SerializesModels;
use Modules\Trips\Models\Trip;

/**
 * A trip was cancelled: the rider or the driver cancelled it before the pickup, or no driver accepted it.
 * The trip is cancelled, with its reason.
 */
class TripCancelled
{
    use SerializesModels;

    public function __construct(public readonly Trip $trip) {}
}
