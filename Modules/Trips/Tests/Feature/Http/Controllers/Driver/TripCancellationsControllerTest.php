<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers\Driver;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Drivers\Tests\Support\CreatesActiveDrivers;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Events\TripCancelled;
use Modules\Trips\Models\Trip;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripCancellationsControllerTest extends TestCase
{
    use CreatesActiveDrivers,
        CreatesUsersWithRoles,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function the_driver_cancels_a_matched_trip_sees_the_reason_and_goes_back_online(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $trip = Trip::factory()->matched()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.cancellation_reason', [
                'code' => 'driver_cancelled',
                'message' => 'Your driver cancelled the trip. Request a new trip.',
            ])
            ->assertJsonPath('data.rider.data.id', $trip->rider_id)
            ->assertJsonMissingPath('data.driver');

        $trip->refresh();
        $this->assertSame(TripStatus::Cancelled, $trip->status);
        $this->assertSame($driver->id, $trip->driver_id);
        $this->assertSame(DriverStatus::Online, $driver->fresh()->currentStatus()->status);
    }

    #[Test]
    public function a_cancel_dispatches_trip_cancelled_once_with_the_trip(): void
    {
        Event::fake([TripCancelled::class]);
        $driver = $this->driver();
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $trip = Trip::factory()->enRoute()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertOk();

        Event::assertDispatchedTimes(TripCancelled::class, 1);
        Event::assertDispatched(TripCancelled::class, fn (TripCancelled $event): bool => $event->trip->is($trip)
            && $event->trip->status === TripStatus::Cancelled);
    }

    #[Test]
    public function a_refused_cancel_dispatches_nothing(): void
    {
        Event::fake([TripCancelled::class]);
        $driver = $this->driver();
        $trip = Trip::factory()->inProgress()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertConflict();

        Event::assertNotDispatched(TripCancelled::class);
    }

    /**
     * Done when: a cancel after pickup is refused.
     */
    #[Test]
    #[TestWith(['inProgress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_after_pickup_or_ended_gives_409(string $state): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->{$state}()->create(['driver_id' => $driver->id]);
        $before = $trip->fresh()->getAttributes();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', 'This trip cannot move to cancelled now.');

        $this->assertSame($before, $trip->fresh()->getAttributes());
    }

    /**
     * A requested trip has no driver: the driver gets the same answer as for a missing trip.
     */
    #[Test]
    public function a_requested_trip_gives_not_found(): void
    {
        $trip = Trip::factory()->requested()->create();

        $this->withToken($this->tokenFor($this->driver(), Channel::DriverApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertNotFound();

        $this->assertSame(TripStatus::Requested, $trip->fresh()->status);
    }

    /**
     * The same answer as a missing trip, so it does not tell whether the trip exists.
     */
    #[Test]
    public function another_driver_gets_the_same_not_found_as_a_missing_trip(): void
    {
        config(['app.debug' => false]);
        $trip = Trip::factory()->matched()->create();
        $missingId = $trip->id + 1;
        $token = $this->tokenFor($this->driver(), Channel::DriverApp);

        $this->withToken($token)
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$trip->id}"]);

        $this->withToken($token)
            ->postJson(route('driver.trips.cancellation.store', $missingId))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$missingId}"]);

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }

    #[Test]
    public function the_rider_of_the_trip_gets_not_found(): void
    {
        $rider = GrantRole::make()->handle($this->driver(), Role::Rider);
        $trip = Trip::factory()->for($rider, 'rider')->matched()->create();

        $this->withToken($this->tokenFor($rider, Channel::DriverApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertNotFound();

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }

    /**
     * The licence expired after the match: the driver can still cancel and is not left busy.
     */
    #[Test]
    public function a_driver_whose_licence_expired_still_cancels(): void
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create(['licence_expires_at' => '2027-03-09']);
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $trip = Trip::factory()->enRoute()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertOk();

        $this->assertSame(TripStatus::Cancelled, $trip->fresh()->status);
        $this->assertSame(DriverStatus::Online, $driver->fresh()->currentStatus()->status);
    }

    #[Test]
    public function a_drivers_user_app_token_is_forbidden(): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->matched()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::UserApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertForbidden();

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $trip = Trip::factory()->matched()->create();

        $this->postJson(route('driver.trips.cancellation.store', $trip))->assertUnauthorized();

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }
}
