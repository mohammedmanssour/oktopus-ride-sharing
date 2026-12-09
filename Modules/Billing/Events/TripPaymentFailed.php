<?php

namespace Modules\Billing\Events;

use Illuminate\Queue\SerializesModels;
use Modules\Trips\Models\Trip;

/**
 * The payment provider refused a payment of a completed trip, and the trip is not fully paid.
 */
class TripPaymentFailed
{
    use SerializesModels;

    public function __construct(public readonly Trip $trip) {}
}
