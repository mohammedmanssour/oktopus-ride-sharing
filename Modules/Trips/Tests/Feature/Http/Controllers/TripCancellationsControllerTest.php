<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Events\TripCancelled;
use Modules\Trips\Models\Trip;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripCancellationsControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function the_rider_cancels_an_en_route_trip_sees_the_reason_and_the_driver_goes_back_online(): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->enRoute()->create();
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.cancellation.store', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.cancellation_reason', ['code' => 'rider_cancelled', 'message' => 'You cancelled the trip.'])
            ->assertJsonPath('data.driver.data.id', $trip->driver_id)
            ->assertJsonMissingPath('data.rider');

        $this->assertSame(TripStatus::Cancelled, $trip->fresh()->status);
        $this->assertSame(DriverStatus::Online, $trip->driver->fresh()->currentStatus()->status);
    }

    #[Test]
    public function a_cancel_dispatches_trip_cancelled_once_with_the_trip(): void
    {
        Event::fake([TripCancelled::class]);
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->requested()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.cancellation.store', $trip))
            ->assertOk();

        Event::assertDispatchedTimes(TripCancelled::class, 1);
        Event::assertDispatched(TripCancelled::class, fn (TripCancelled $event): bool => $event->trip->is($trip)
            && $event->trip->status === TripStatus::Cancelled);
    }

    #[Test]
    public function a_refused_cancel_dispatches_nothing(): void
    {
        Event::fake([TripCancelled::class]);
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->inProgress()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.cancellation.store', $trip))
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
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->{$state}()->create();
        $before = $trip->fresh()->getAttributes();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.cancellation.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', 'This trip cannot move to cancelled now.');

        $this->assertSame($before, $trip->fresh()->getAttributes());
    }

    /**
     * The same answer as a missing trip, so it does not tell whether the trip exists.
     */
    #[Test]
    public function another_users_trip_gives_the_same_not_found_as_a_missing_trip(): void
    {
        config(['app.debug' => false]);
        $trip = Trip::factory()->requested()->create();
        $missingId = $trip->id + 1;
        $token = $this->tokenFor(User::factory()->create(), Channel::UserApp);

        $this->withToken($token)
            ->postJson(route('trips.cancellation.store', $trip))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$trip->id}"]);

        $this->withToken($token)
            ->postJson(route('trips.cancellation.store', $missingId))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$missingId}"]);

        $this->assertSame(TripStatus::Requested, $trip->fresh()->status);
    }

    #[Test]
    public function a_driver_app_token_is_forbidden(): void
    {
        $rider = $this->userWithRole(Role::Driver);
        $trip = Trip::factory()->for($rider, 'rider')->requested()->create();

        $this->withToken($this->tokenFor($rider, Channel::DriverApp))
            ->postJson(route('trips.cancellation.store', $trip))
            ->assertForbidden();

        $this->assertSame(TripStatus::Requested, $trip->fresh()->status);
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $trip = Trip::factory()->requested()->create();

        $this->postJson(route('trips.cancellation.store', $trip))->assertUnauthorized();

        $this->assertSame(TripStatus::Requested, $trip->fresh()->status);
    }
}
