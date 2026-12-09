<?php

namespace Modules\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Billing\Events\TripPaymentFailed;
use Modules\Billing\Notifications\TripPaymentFailedNotification;

/**
 * Emails the rider when the payment for their completed trip failed.
 *
 * It is queued: a slow mail server never slows the charge. The job retries only when the send throws, so the
 * rider gets the email once.
 */
class NotifyRiderOfFailedPaymentListener implements ShouldQueue
{
    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    public function handle(TripPaymentFailed $event): void
    {
        $event->trip->rider->notify(new TripPaymentFailedNotification($event->trip));
    }
}
