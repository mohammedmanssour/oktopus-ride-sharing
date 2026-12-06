<?php

namespace Modules\Trips\Jobs;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Trips\Actions\FindNearbyDrivers;
use Modules\Trips\Data\NearbyDriverData;
use Modules\Trips\Models\Trip;
use Modules\Trips\Notifications\TripRequestedNotification;

/**
 * Searches for the nearby drivers of a requested trip and sends each one a trip notification, with their
 * distance to the pickup.
 *
 * Each try goes back to the queue for trips.matching.search_retry_seconds and searches again, until
 * trips.matching.search_seconds after the trip request. Every try notifies every nearby driver. A trip that is
 * no longer requested ends the job. CheckTripWasAcceptedListener cancels a trip no driver accepted.
 */
class NotifyNearbyDriversOfTripJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Trip $trip) {}

    /**
     * The queue gives up on the job one wait after the search ends, so a last try that starts late runs and
     * does not end up in the failed jobs.
     */
    public function retryUntil(): CarbonInterface
    {
        return $this->searchEndsAt()->addSeconds($this->retrySeconds());
    }

    /**
     * A try that throws waits as long as a try that found nobody, so an error does not loop the job, and the
     * drivers it notified, without a pause.
     */
    public function backoff(): int
    {
        return $this->retrySeconds();
    }

    public function handle(): void
    {
        if (! $this->trip->isRequested()) {
            return;
        }

        FindNearbyDrivers::make()->handle($this->trip)->each(
            fn (NearbyDriverData $nearby) => $nearby->driver->notify(new TripRequestedNotification($this->trip, $nearby->distance_metres)),
        );

        if (now()->addSeconds($this->retrySeconds())->lessThan($this->searchEndsAt())) {
            $this->release($this->retrySeconds());
        }
    }

    /**
     * The search ends trips.matching.search_seconds after the trip request.
     */
    private function searchEndsAt(): CarbonInterface
    {
        return $this->trip->created_at->addSeconds(config('trips.matching.search_seconds'));
    }

    private function retrySeconds(): int
    {
        return config('trips.matching.search_retry_seconds');
    }
}
