<?php

namespace Modules\Trips\Tests\Feature\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Events\NoDriverAcceptedTrip;
use Modules\Trips\Events\TripRequested;
use Modules\Trips\Listeners\CheckTripWasAcceptedListener;
use Modules\Trips\Models\Trip;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CheckTripWasAcceptedListenerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The queue fake does not record a delay, so the delay is checked on withDelay().
     */
    #[Test]
    public function it_is_queued_after_the_commit_with_the_search_time_as_its_delay(): void
    {
        Queue::fake([CallQueuedListener::class]);
        $listener = new CheckTripWasAcceptedListener;
        $event = new TripRequested(Trip::factory()->requested()->create());

        event($event);

        $this->assertInstanceOf(ShouldQueueAfterCommit::class, $listener);
        $this->assertInstanceOf(ShouldHandleEventsAfterCommit::class, $listener);
        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === CheckTripWasAcceptedListener::class);
        $this->assertSame(300, $listener->withDelay($event));
    }

    #[Test]
    public function the_delay_comes_from_configuration(): void
    {
        config(['trips.matching.search_seconds' => 60]);
        $event = new TripRequested(Trip::factory()->requested()->create());

        $this->assertSame(60, (new CheckTripWasAcceptedListener)->withDelay($event));
    }

    #[Test]
    public function a_trip_still_requested_dispatches_no_driver_accepted_trip_once_with_the_trip(): void
    {
        Event::fake([NoDriverAcceptedTrip::class]);
        $trip = Trip::factory()->requested()->create();

        (new CheckTripWasAcceptedListener)->handle(new TripRequested($trip));

        Event::assertDispatchedTimes(NoDriverAcceptedTrip::class, 1);
        Event::assertDispatched(NoDriverAcceptedTrip::class, fn (NoDriverAcceptedTrip $event): bool => $event->trip->is($trip));
    }

    #[Test]
    #[TestWith([TripStatus::Matched])]
    #[TestWith([TripStatus::Cancelled])]
    public function a_trip_that_is_no_longer_requested_dispatches_nothing(TripStatus $status): void
    {
        Event::fake([NoDriverAcceptedTrip::class]);
        $trip = Trip::factory()->requested()->create();
        $trip->update(['status' => $status]);

        (new CheckTripWasAcceptedListener)->handle(new TripRequested($trip));

        Event::assertNotDispatched(NoDriverAcceptedTrip::class);
    }
}
