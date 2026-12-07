<?php

namespace Modules\Trips\Tests\Feature\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Events\NoDriverAcceptedTrip;
use Modules\Trips\Events\TripCancelled;
use Modules\Trips\Models\Trip;
use Modules\Trips\Notifications\TripCancelledNotification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CancelTripNoDriverAcceptedListenerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
    }

    #[Test]
    public function a_requested_trip_is_cancelled_and_the_rider_gets_one_database_notification_with_the_trip_and_the_reason(): void
    {
        $trip = Trip::factory()->requested()->create();

        event(new NoDriverAcceptedTrip($trip));

        $trip->refresh();
        $this->assertSame(TripStatus::Cancelled, $trip->status);
        $this->assertSame(TripCancellationReason::NoDriverAccepted, $trip->cancellation_reason);
        $notification = $trip->rider->notifications()->sole();
        $this->assertSame(TripCancelledNotification::class, $notification->type);
        $this->assertSame(['trip_id' => $trip->id, 'cancellation_reason' => 'no_driver_accepted'], $notification->data);
    }

    /**
     * The notification is queued, so a failed send is retried on its own and never undoes or repeats the cancel.
     */
    #[Test]
    public function the_rider_notification_is_queued(): void
    {
        Notification::fake();
        $trip = Trip::factory()->requested()->create();

        event(new NoDriverAcceptedTrip($trip));

        Notification::assertSentTo($trip->rider, TripCancelledNotification::class, fn (TripCancelledNotification $notification): bool => $notification instanceof ShouldQueue && $notification->trip->is($trip));
    }

    #[Test]
    public function the_cancel_dispatches_trip_cancelled_once_with_the_trip(): void
    {
        Event::fake([TripCancelled::class]);
        $trip = Trip::factory()->requested()->create();

        event(new NoDriverAcceptedTrip($trip));

        Event::assertDispatchedTimes(TripCancelled::class, 1);
        Event::assertDispatched(TripCancelled::class, fn (TripCancelled $event): bool => $event->trip->is($trip)
            && $event->trip->status === TripStatus::Cancelled);
    }

    #[Test]
    public function a_trip_matched_before_the_event_dispatches_no_trip_cancelled(): void
    {
        Event::fake([TripCancelled::class]);
        $trip = Trip::factory()->matched()->create();

        event(new NoDriverAcceptedTrip($trip));

        Event::assertNotDispatched(TripCancelled::class);
    }

    #[Test]
    public function a_trip_matched_before_the_event_stays_matched_and_the_rider_gets_nothing(): void
    {
        Notification::fake();
        $trip = Trip::factory()->matched()->create();

        event(new NoDriverAcceptedTrip($trip));

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
        Notification::assertNothingSent();
    }
}
