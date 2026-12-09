<?php

namespace Modules\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Billing\Actions\ChargeTrip;
use Modules\Billing\Events\TripPaid;
use Modules\Trips\Events\TripCompleted;

/**
 * The rider pays for a trip that was completed (ChargeTrip). When the charge makes the trip fully paid, it
 * dispatches TripPaid.
 *
 * It is queued: the completion of a trip never waits for the provider, and never depends on the payment.
 *
 * It is safe to run twice: a trip that is fully paid gets no charge and no second TripPaid, and a payment that still waits goes to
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

        if ($event->trip->fresh()->is_fully_paid) {
            event(new TripPaid($event->trip));
        }
    }
}
