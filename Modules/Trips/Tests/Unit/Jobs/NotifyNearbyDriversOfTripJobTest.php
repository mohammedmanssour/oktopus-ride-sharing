<?php

namespace Modules\Trips\Tests\Unit\Jobs;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Jobs\NotifyNearbyDriversOfTripJob;
use Modules\Trips\Models\Trip;
use Modules\Trips\Notifications\TripRequestedNotification;
use Modules\Trips\Tests\Support\CreatesNearbyDrivers;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class NotifyNearbyDriversOfTripJobTest extends TestCase
{
    use CreatesNearbyDrivers,
        RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        Notification::fake();
        $this->trip = Trip::factory()->requested()->create();
    }

    #[Test]
    public function each_nearby_driver_gets_a_trip_notification_with_their_distance_and_the_job_searches_again_in_30_seconds(): void
    {
        $near = $this->driverNorthOf($this->trip->pickup, 1_000);
        $alsoNear = $this->driverNorthOf($this->trip->pickup, 1_500);
        $far = $this->driverNorthOf($this->trip->pickup, 2_001);
        $job = new NotifyNearbyDriversOfTripJob($this->trip);

        $this->runTry($job)->assertReleased(delay: 30);

        Notification::assertSentToTimes($near, TripRequestedNotification::class, 1);
        Notification::assertSentTo($near, fn (TripRequestedNotification $notification): bool => $notification->trip->is($this->trip) && $notification->distanceMetres === 1_000);
        Notification::assertSentToTimes($alsoNear, TripRequestedNotification::class, 1);
        Notification::assertNotSentTo($far, TripRequestedNotification::class);
    }

    #[Test]
    public function with_no_driver_accepted_the_job_searches_again_in_30_seconds(): void
    {
        $this->runTry(new NotifyNearbyDriversOfTripJob($this->trip))->assertReleased(delay: 30);

        Notification::assertNothingSent();
    }

    #[Test]
    public function every_try_notifies_every_nearby_driver_again(): void
    {
        $driver = $this->driverNorthOf($this->trip->pickup, 1_000);
        $job = new NotifyNearbyDriversOfTripJob($this->trip);
        $this->runTry($job);

        $this->travel(30)->seconds();
        $this->runTry($job);

        Notification::assertSentToTimes($driver, TripRequestedNotification::class, 2);
    }

    #[Test]
    public function the_job_searches_until_5_minutes_after_the_request(): void
    {
        $job = new NotifyNearbyDriversOfTripJob($this->trip);

        $this->travelTo(Carbon::parse('2027-03-10 10:04:29'));
        $this->runTry($job)->assertReleased(delay: 30);

        $this->travelTo(Carbon::parse('2027-03-10 10:04:30'));
        $this->runTry($job)->assertNotReleased();
    }

    #[Test]
    public function the_last_try_still_notifies_the_nearby_drivers(): void
    {
        $job = new NotifyNearbyDriversOfTripJob($this->trip);
        $this->travelTo(Carbon::parse('2027-03-10 10:04:30'));
        $driver = $this->driverNorthOf($this->trip->pickup, 1_000);

        $this->runTry($job)->assertNotReleased();

        Notification::assertSentToTimes($driver, TripRequestedNotification::class, 1);
    }

    #[Test]
    public function the_search_time_and_the_wait_between_tries_come_from_configuration(): void
    {
        config(['trips.matching.search_seconds' => 60, 'trips.matching.search_retry_seconds' => 10]);
        $job = new NotifyNearbyDriversOfTripJob($this->trip);

        $this->travelTo(Carbon::parse('2027-03-10 10:00:49'));
        $this->runTry($job)->assertReleased(delay: 10);

        $this->travelTo(Carbon::parse('2027-03-10 10:00:50'));
        $this->runTry($job)->assertNotReleased();
    }

    /**
     * A try that throws waits like a try that found nobody, so an error does not loop the job without a pause.
     */
    #[Test]
    public function a_failed_try_waits_the_same_30_seconds_before_the_next_one(): void
    {
        $this->assertSame(30, (new NotifyNearbyDriversOfTripJob($this->trip))->backoff());

        config(['trips.matching.search_retry_seconds' => 10]);

        $this->assertSame(10, (new NotifyNearbyDriversOfTripJob($this->trip))->backoff());
    }

    /**
     * The search counts from the trip request, not from the dispatch. The queue gives up on the job one wait
     * after the search ends, so a last try that starts late still runs.
     */
    #[Test]
    public function the_queue_retries_the_job_until_5_minutes_after_the_request_plus_one_wait(): void
    {
        $this->travel(2)->minutes();
        $job = new NotifyNearbyDriversOfTripJob($this->trip);

        $this->assertSame('2027-03-10 10:05:30', $job->retryUntil()->toDateTimeString());
    }

    /**
     * A trip a driver accepted, or one that was cancelled, needs no more drivers.
     */
    #[Test]
    #[TestWith([TripStatus::Matched])]
    #[TestWith([TripStatus::Cancelled])]
    public function a_trip_that_is_no_longer_requested_ends_the_job_with_no_notification(TripStatus $status): void
    {
        $this->driverNorthOf($this->trip->pickup, 1_000);
        $job = new NotifyNearbyDriversOfTripJob($this->trip);
        $this->trip->update(['status' => $status]);

        $this->runTry($job)->assertNotReleased();

        Notification::assertNothingSent();
    }

    private function runTry(NotifyNearbyDriversOfTripJob $job): NotifyNearbyDriversOfTripJob
    {
        $job->withFakeQueueInteractions()->handle();

        return $job;
    }
}
