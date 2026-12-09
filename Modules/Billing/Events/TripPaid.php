<?php

namespace Modules\Billing\Events;

use Illuminate\Queue\SerializesModels;
use Modules\Trips\Models\Trip;

/**
 * A completed trip became fully paid: its succeeded payments cover its final fare.
 */
class TripPaid
{
    use SerializesModels;

    public function __construct(public readonly Trip $trip) {}
}
