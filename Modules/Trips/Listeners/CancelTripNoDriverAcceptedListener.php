<?php

namespace Modules\Trips\Listeners;

use Modules\Trips\Actions\CancelTripNoDriverAccepted;
use Modules\Trips\Events\NoDriverAcceptedTrip;
use Modules\Trips\Events\TripCancelled;
use Modules\Trips\Notifications\TripCancelledNotification;

/**
 * Cancels a trip that no driver accepted during the search for drivers, then dispatches TripCancelled and notifies
 * the rider. Both happen only when this run cancelled the trip, so a trip matched in the meantime sends nothing.
 */
class CancelTripNoDriverAcceptedListener
{
    public function handle(NoDriverAcceptedTrip $event): void
    {
        if (! CancelTripNoDriverAccepted::make()->handle($event->trip)) {
            return;
        }

        event(new TripCancelled($event->trip));
        $event->trip->rider->notify(new TripCancelledNotification($event->trip));
    }
}
