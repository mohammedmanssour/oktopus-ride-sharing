<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers\Driver;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Models\DriverApplication;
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

class TripDeparturesControllerTest extends TestCase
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
    public function the_driver_of_a_matched_trip_departs(): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->matched()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.departure.store', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', 'en_route')
            ->assertJsonPath('data.departed_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.rider.data', [
                'id' => $trip->rider_id,
                'name' => $trip->rider->name,
                'profile_picture' => $trip->rider->profile_picture->url(),
            ])
            ->assertJsonMissingPath('data.driver')
            ->assertJsonMissingPath('data.rider_id');

        $this->assertSame(TripStatus::EnRoute, $trip->fresh()->status);
    }

    /**
     * A trip cannot skip a step or move back.
     */
    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_that_is_not_matched_gives_409(string $state): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->{$state}()->create(['driver_id' => $driver->id]);
        $before = $trip->fresh()->getAttributes();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.departure.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', 'This trip cannot move to en route now.');

        $this->assertSame($before, $trip->fresh()->getAttributes());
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
            ->postJson(route('driver.trips.departure.store', $trip))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$trip->id}"]);

        $this->withToken($token)
            ->postJson(route('driver.trips.departure.store', $missingId))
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
            ->postJson(route('driver.trips.departure.store', $trip))
            ->assertNotFound();

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }

    /**
     * The licence expired after the match: the driver still finishes the trip they have.
     */
    #[Test]
    public function a_driver_whose_licence_expired_still_departs(): void
    {
        $driver = $this->driverWithAnExpiredLicence();
        $trip = Trip::factory()->matched()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.departure.store', $trip))
            ->assertOk();

        $this->assertSame(TripStatus::EnRoute, $trip->fresh()->status);
    }

    #[Test]
    public function a_drivers_user_app_token_is_forbidden(): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->matched()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::UserApp))
            ->postJson(route('driver.trips.departure.store', $trip))
            ->assertForbidden();

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $trip = Trip::factory()->matched()->create();

        $this->postJson(route('driver.trips.departure.store', $trip))->assertUnauthorized();

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }

    private function driverWithAnExpiredLicence(): User
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create(['licence_expires_at' => '2027-03-09']);

        return $driver;
    }
}
