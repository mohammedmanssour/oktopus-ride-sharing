<?php

namespace Modules\Trips\Tests\Feature\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Support\Point;
use Modules\Trips\Jobs\NotifyNearbyDriversOfTripJob;
use Modules\Trips\Listeners\NotifyNearbyDriversOfTripListener;
use Modules\Trips\Models\Trip;
use Modules\Trips\Notifications\TripRequestedNotification;
use Modules\Trips\Tests\Support\CreatesNearbyDrivers;
use Modules\Trips\Tests\Support\FakesMapsProvider;
use Modules\Users\Enums\Channel;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NotifyNearbyDriversOfTripListenerTest extends TestCase
{
    use CreatesNearbyDrivers,
        CreatesRidersWithPaymentMethods,
        CreatesUsersWithRoles,
        FakesMapsProvider,
        RefreshDatabase;

    private City $city;

    /**
     * The delayed CheckTripWasAcceptedListener is faked: on the sync test queue it would run at once and cancel
     * the trip under test. It has its own tests.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $this->city = Tariff::factory()->current()->create()->city;
        Queue::fake([CallQueuedListener::class]);
    }

    #[Test]
    public function it_runs_after_the_commit(): void
    {
        $this->assertInstanceOf(ShouldHandleEventsAfterCommit::class, new NotifyNearbyDriversOfTripListener);
    }

    #[Test]
    public function each_nearby_driver_gets_one_trip_notification_and_a_driver_outside_the_radius_gets_none(): void
    {
        Notification::fake();
        $near = $this->driverNorthOf($this->pickup(), 1_000);
        $alsoNear = $this->driverNorthOf($this->pickup(), 1_999);
        $far = $this->driverNorthOf($this->pickup(), 2_001);

        $this->requestTrip()->assertCreated();

        Notification::assertSentToTimes($near, TripRequestedNotification::class, 1);
        Notification::assertSentToTimes($alsoNear, TripRequestedNotification::class, 1);
        Notification::assertNotSentTo($far, TripRequestedNotification::class);
    }

    #[Test]
    public function the_notification_goes_on_the_database_channel_with_the_trip_and_the_drivers_distance_and_no_rider_identity(): void
    {
        $driver = $this->driverNorthOf($this->pickup(), 1_000);
        $rider = $this->riderWithPaymentMethod();

        $this->requestTrip($rider)->assertCreated();

        $trip = Trip::query()->sole();
        $notification = $driver->notifications()->sole();
        $this->assertSame(TripRequestedNotification::class, $notification->type);
        $this->assertSame([
            'trip_id' => $trip->id,
            'pickup' => ['latitude' => 0, 'longitude' => 0],
            'dropoff' => ['latitude' => 0.111, 'longitude' => 0],
            'estimate' => $trip->estimate->transform(),
            'estimate_is_approximate' => false,
            'distance_metres' => 1_000,
        ], $notification->data);
        $this->assertStringNotContainsString($rider->name, json_encode($notification->data, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($rider->email, json_encode($notification->data, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_trip_with_an_approximate_estimate_notifies_the_nearby_drivers_the_same_way(): void
    {
        $driver = $this->driverNorthOf($this->pickup(), 1_000);
        $this->fakeMapsProvider()->timesOut();

        $this->requestTrip()->assertCreated();

        $data = $driver->notifications()->sole()->data;
        $this->assertTrue($data['estimate_is_approximate']);
        $this->assertSame(Trip::query()->sole()->id, $data['trip_id']);
    }

    #[Test]
    public function the_rider_who_is_also_a_nearby_driver_gets_no_notification(): void
    {
        Notification::fake();
        $rider = $this->driverNorthOf($this->pickup(), 1_000);
        BillingProfile::factory()->for($rider)->withDefaultPaymentMethod()->create();

        $this->requestTrip($rider)->assertCreated();

        Notification::assertNothingSent();
    }

    /**
     * The notifications go out on the queue, so a slow or failed search never fails the trip request.
     */
    #[Test]
    public function the_trip_request_queues_the_search_once_with_the_new_trip_and_does_not_wait_for_it(): void
    {
        Queue::fake([NotifyNearbyDriversOfTripJob::class, CallQueuedListener::class]);
        Notification::fake();
        $this->driverNorthOf($this->pickup(), 1_000);

        $this->requestTrip()->assertCreated();

        Queue::assertPushedTimes(NotifyNearbyDriversOfTripJob::class, 1);
        Queue::assertPushed(NotifyNearbyDriversOfTripJob::class, fn (NotifyNearbyDriversOfTripJob $job): bool => $job->trip->is(Trip::query()->sole()));
        Notification::assertNothingSent();
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function requestTrip(?User $rider = null): TestResponse
    {
        return $this->withToken($this->tokenFor($rider ?? $this->riderWithPaymentMethod(), Channel::UserApp))
            ->postJson(route('trips.store'), [
                'city_id' => $this->city->id,
                'pickup' => ['latitude' => 0, 'longitude' => 0],
                'dropoff' => ['latitude' => 0.111, 'longitude' => 0],
            ]);
    }

    private function pickup(): Point
    {
        return Point::fromArray(['latitude' => 0, 'longitude' => 0]);
    }
}
