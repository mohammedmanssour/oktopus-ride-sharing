<?php

namespace Modules\Trips\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Modules\Trips\Actions\FindNearbyDrivers;
use Modules\Trips\Data\NearbyDriverData;
use Modules\Trips\Events\TripRequested;
use Modules\Trips\Notifications\TripRequestedNotification;

/**
 * Sends each nearby driver of a requested trip one trip notification, with their distance to the pickup.
 *
 * It is queued after the commit, so a slow or failed listener never fails the trip request, and a request
 * that rolls back tells nobody. A queued listener ignores ShouldHandleEventsAfterCommit; ShouldQueueAfterCommit
 * makes it wait (see NotifyApplicantOfDecision). It tries once: a retry would send a second notification to
 * the drivers the first try reached.
 */
class NotifyNearbyDriversOfTrip implements ShouldHandleEventsAfterCommit, ShouldQueueAfterCommit
{
    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 1;

    public function handle(TripRequested $event): void
    {
        FindNearbyDrivers::make()->handle($event->trip)->each(
            fn (NearbyDriverData $nearby) => $nearby->driver->notify(new TripRequestedNotification($event->trip, $nearby->distance_metres)),
        );
    }
}
