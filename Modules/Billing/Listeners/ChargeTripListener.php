<?php

namespace Modules\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Billing\Actions\ChargeTrip;
use Modules\Trips\Events\TripCompleted;

/**
 * The rider pays for a trip that was completed (ChargeTrip).
 *
 * It is queued: the completion of a trip never waits for the provider, and never depends on the payment.
 *
 * It is safe to run twice: a trip that is fully paid gets no charge, and a payment that still waits goes to
 * the provider again with the same idempotency key. So a worker that stops during a charge loses no payment
 * and makes no second one: the job runs again.
 */
class ChargeTripListener implements ShouldQueue
{
    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    public function handle(TripCompleted $event): void
    {
        if ($event->trip->is_fully_paid) {
            return;
        }

        ChargeTrip::make()->handle($event->trip);
    }
}
