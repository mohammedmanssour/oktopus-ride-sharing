<?php

namespace Modules\Trips\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Billing\Events\TripPaid;
use Modules\Trips\Notifications\TripReceiptNotification;

/**
 * Emails the rider the receipt of their trip when the trip becomes fully paid. Billing dispatches TripPaid
 * once for a trip, so the rider gets one receipt. A trip that is not fully paid gets no receipt.
 *
 * It is queued: a slow mail server never slows the payment. The job retries only when the send throws, so a
 * retry sends no second receipt.
 */
class SendTripReceiptListener implements ShouldQueue
{
    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    public function handle(TripPaid $event): void
    {
        $event->trip->rider->notify(new TripReceiptNotification($event->trip));
    }
}
