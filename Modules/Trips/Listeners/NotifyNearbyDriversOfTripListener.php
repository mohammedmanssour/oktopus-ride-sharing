<?php

namespace Modules\Trips\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Modules\Trips\Events\TripRequested;
use Modules\Trips\Jobs\NotifyNearbyDriversOfTripJob;

/**
 * Queues the nearby-driver search of a requested trip. It runs after the commit, so a request that rolls
 * back tells nobody, and the queue keeps a slow or failed search from failing the trip request.
 */
class NotifyNearbyDriversOfTripListener implements ShouldHandleEventsAfterCommit
{
    public function handle(TripRequested $event): void
    {
        NotifyNearbyDriversOfTripJob::dispatch($event->trip);
    }
}
