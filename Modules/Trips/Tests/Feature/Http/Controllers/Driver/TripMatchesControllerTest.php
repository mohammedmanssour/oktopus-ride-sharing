<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers\Driver;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\DriverLicenceExpiredException;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Drivers\Tests\Support\CreatesActiveDrivers;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Models\Trip;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripMatchesControllerTest extends TestCase
{
    use CreatesActiveDrivers,
        CreatesRidersWithPaymentMethods,
        CreatesUsersWithRoles,
        FakesPaymentProvider,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function an_online_driver_accepts_a_requested_trip_and_becomes_busy(): void
    {
        $driver = $this->onlineDriver();
        $online = $driver->currentDriverStatus;
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertCreated()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', 'matched')
            ->assertJsonPath('data.rider.data', [
                'id' => $trip->rider_id,
                'name' => $trip->rider->name,
                'profile_picture' => $trip->rider->profile_picture->url(),
            ])
            ->assertJsonMissingPath('data.driver')
            ->assertJsonPath('data.matched_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.city.data.id', $trip->city_id);

        $trip->refresh();
        $this->assertSame(TripStatus::Matched, $trip->status);
        $this->assertSame($driver->id, $trip->driver_id);
        $this->assertSame('2027-03-10 10:00:00', $trip->matched_at->toDateTimeString());
        $busy = $driver->driverStatusChanges()->where('previous_id', $online->id)->sole();
        $this->assertSame(DriverStatus::Busy, $busy->status);
        $this->assertSame(2, $driver->driverStatusChanges()->count());
    }

    #[Test]
    public function the_answer_has_the_riders_public_data_but_no_email(): void
    {
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($this->onlineDriver(), Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertCreated()
            ->assertJsonPath('data.rider.data.id', $trip->rider_id)
            ->assertJsonMissingPath('data.rider_id')
            ->assertJsonMissing(['email' => $trip->rider->email]);
    }

    /**
     * The answer names only the requested id, so it does not tell whether the trip exists.
     */
    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_that_is_not_requested_gives_the_same_not_found_as_a_missing_trip(string $state): void
    {
        config(['app.debug' => false]);
        $trip = Trip::factory()->{$state}()->create();
        $before = $trip->fresh()->getAttributes();
        $missingId = $trip->id + 1;
        $driver = $this->onlineDriver();
        $token = $this->tokenFor($driver, Channel::DriverApp);

        $this->withToken($token)
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$trip->id}"]);

        $this->withToken($token)
            ->postJson(route('driver.trips.match.store', $missingId))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$missingId}"]);

        $this->assertSame($before, $trip->fresh()->getAttributes());
        $this->assertSame(1, $driver->driverStatusChanges()->count());
    }

    #[Test]
    public function a_trip_id_that_is_not_a_number_gives_not_found(): void
    {
        $this->withToken($this->tokenFor($this->onlineDriver(), Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', 'abc'))
            ->assertNotFound();
    }

    #[Test]
    public function the_rider_of_the_trip_cannot_accept_it(): void
    {
        $driver = GrantRole::make()->handle($this->onlineDriver(), Role::Rider);
        $trip = Trip::factory()->for($driver, 'rider')->requested()->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', 'You cannot accept your own trip.');

        $this->assertTripStaysRequested($trip, $driver, 1);
    }

    /**
     * Another driver wins after this driver's checks: their match lands while this driver is marked busy.
     * The competing update runs inside this driver's transaction, so it rolls back with it; the trip
     * keeps the winner in MatchTripTest and in MatchTripRaceTest.
     */
    #[Test]
    public function a_driver_who_loses_the_race_gets_409_and_stays_online(): void
    {
        $driver = $this->onlineDriver();
        $trip = $this->requestedTrip();
        $winner = User::factory()->create();
        DriverStatusChange::creating(function () use ($trip, $winner): void {
            Trip::query()->whereKey($trip->id)->update([
                'status' => TripStatus::Matched,
                'driver_id' => $winner->id,
                'matched_at' => now(),
            ]);
        });

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', 'This trip is no longer available.');

        $this->assertSame(1, $driver->driverStatusChanges()->count());
        $this->assertSame(DriverStatus::Online, $driver->fresh()->currentStatus()->status);
    }

    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    public function a_driver_with_an_open_trip_as_a_rider_cannot_accept(string $state): void
    {
        $driver = $this->onlineDriver();
        Trip::factory()->for($driver, 'rider')->{$state}()->create();
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', 'You have an open trip as a rider.');

        $this->assertTripStaysRequested($trip, $driver, 1);
    }

    #[Test]
    public function a_driver_who_never_went_online_gets_the_offline_conflict(): void
    {
        $driver = $this->driver();
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', (new DriverOfflineException)->getMessage());

        $this->assertTripStaysRequested($trip, $driver, 0);
    }

    #[Test]
    public function a_rider_with_a_declined_card_gets_no_match_and_the_driver_reads_why(): void
    {
        $this->fakePaymentProvider()->payments()->declines();
        $driver = $this->onlineDriver();
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertUnprocessable()
            ->assertJsonPath('message', "The rider's payment method was refused. You cannot accept this trip.");

        $this->assertTripStaysRequested($trip, $driver, 1);
        $this->assertSame(DriverStatus::Online, $driver->fresh()->currentStatus()->status);
    }

    #[Test]
    public function an_offline_driver_gets_the_offline_conflict(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->offline()->after(DriverStatusChange::factory()->for($driver)->online()->create())->create();
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', (new DriverOfflineException)->getMessage());

        $this->assertTripStaysRequested($trip, $driver, 2);
    }

    #[Test]
    public function a_busy_driver_gets_the_busy_conflict(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', (new DriverBusyException)->getMessage());

        $this->assertTripStaysRequested($trip, $driver, 1);
    }

    #[Test]
    public function a_trip_that_is_not_requested_is_checked_before_the_rider(): void
    {
        $driver = GrantRole::make()->handle($this->driver(), Role::Rider);
        $trip = Trip::factory()->for($driver, 'rider')->completed()->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertNotFound();
    }

    /**
     * The driver's own requested trip is also an open trip as a rider, and the driver is offline.
     */
    #[Test]
    public function a_driver_with_an_expired_licence_is_forbidden(): void
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create(['licence_expires_at' => '2027-03-09']);
        DriverStatusChange::factory()->for($driver)->online()->create();
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertForbidden()
            ->assertJsonPath('message', (new DriverLicenceExpiredException)->getMessage());

        $this->assertTripStaysRequested($trip, $driver, 1);
    }

    #[Test]
    public function a_rider_is_forbidden(): void
    {
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::DriverApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertForbidden();

        $this->assertSame(TripStatus::Requested, $trip->fresh()->status);
    }

    #[Test]
    public function a_drivers_user_app_token_is_forbidden(): void
    {
        $driver = $this->onlineDriver();
        $trip = $this->requestedTrip();

        $this->withToken($this->tokenFor($driver, Channel::UserApp))
            ->postJson(route('driver.trips.match.store', $trip))
            ->assertForbidden();

        $this->assertTripStaysRequested($trip, $driver, 1);
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $trip = $this->requestedTrip();

        $this->postJson(route('driver.trips.match.store', $trip))->assertUnauthorized();

        $this->assertSame(TripStatus::Requested, $trip->fresh()->status);
    }

    /**
     * A refused match changes nothing: the trip is requested with no driver, and the driver keeps their status rows.
     */
    private function assertTripStaysRequested(Trip $trip, User $driver, int $statusRows): void
    {
        $trip->refresh();
        $this->assertSame(TripStatus::Requested, $trip->status);
        $this->assertNull($trip->driver_id);
        $this->assertNull($trip->matched_at);
        $this->assertSame($statusRows, $driver->driverStatusChanges()->count());
    }

    /**
     * An active driver with an online row as their newest status.
     */
    private function onlineDriver(): User
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->for($driver)->online()->create();

        return $driver->load('currentDriverStatus');
    }

    /**
     * A requested trip whose rider has a default payment method, so the authorization at the match succeeds.
     */
    private function requestedTrip(): Trip
    {
        return Trip::factory()->for($this->riderWithPaymentMethod(), 'rider')->requested()->create();
    }
}
