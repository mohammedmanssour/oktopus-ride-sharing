<?php

namespace Modules\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Billing\Models\Payment;
use Modules\Trips\Events\TripCancelled;

/**
 * Gives back the money the provider reserved for a trip that was cancelled: each authorized payment of the
 * trip is released at the provider and becomes released. A trip that no driver accepted has no payment, and
 * nothing happens.
 *
 * It is queued: the cancel of a trip never waits for the provider. No error is thrown: the trip is cancelled,
 * with the money given back or not. An error is reported, and the payment stays authorized.
 *
 * It is safe to run twice: the second run finds no authorized payment.
 */
class ReleaseAuthorizedPaymentListener implements ShouldQueue
{
    public function handle(TripCancelled $event): void
    {
        $event->trip->payments->authorized()->each(
            fn (Payment $payment) => rescue(fn () => $payment->release()),
        );
    }
}
