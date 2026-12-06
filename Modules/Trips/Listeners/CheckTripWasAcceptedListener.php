<?php

namespace Modules\Trips\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Modules\Trips\Events\NoDriverAcceptedTrip;
use Modules\Trips\Events\TripRequested;

/**
 * Runs trips.matching.search_seconds after a trip request, when the search for drivers is over. A trip that
 * is still requested then dispatches NoDriverAcceptedTrip, so it gets cancelled even when the search job failed.
 *
 * It is queued after the commit (see NotifyApplicantOfDecision), and the trip is read again when it runs.
 */
class CheckTripWasAcceptedListener implements ShouldHandleEventsAfterCommit, ShouldQueueAfterCommit
{
    public function handle(TripRequested $event): void
    {
        if ($event->trip->isRequested()) {
            event(new NoDriverAcceptedTrip($event->trip));
        }
    }

    /**
     * The seconds the job waits before it runs.
     */
    public function withDelay(TripRequested $event): int
    {
        return config('trips.matching.search_seconds');
    }
}
