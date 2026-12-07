<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers\Driver;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Exceptions\DriverLicenceExpiredException;
use Modules\Drivers\Exceptions\NoDriverProfileException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Drivers\Tests\Support\CreatesActiveDrivers;
use Modules\Trips\Models\Trip;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripsControllerTest extends TestCase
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
    #[TestWith(['never online'])]
    #[TestWith(['offline'])]
    #[TestWith(['online'])]
    #[TestWith(['busy'])]
    public function an_active_driver_views_a_requested_trip_whatever_their_status(string $status): void
    {
        $driver = $this->driver();
        if ($status === 'offline') {
            DriverStatusChange::factory()->offline()->after(DriverStatusChange::factory()->for($driver)->online()->create())->create();
        }
        if (in_array($status, ['online', 'busy'], true)) {
            DriverStatusChange::factory()->for($driver)->{$status}()->create();
        }
        $trip = Trip::factory()->requested()->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.city.data.id', $trip->city_id)
            ->assertJsonPath('data.pickup', ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertJsonPath('data.dropoff', ['latitude' => 25.1972, 'longitude' => 55.2744])
            ->assertJsonPath('data.distance_metres', 917)
            ->assertJsonPath('data.estimate.raw', $trip->estimate->getAmount());
    }

    #[Test]
    public function a_driver_sees_that_a_requested_trips_estimate_is_approximate(): void
    {
        $trip = Trip::factory()->requested()->approximate()->create();

        $this->withToken($this->tokenFor($this->driver(), Channel::DriverApp))
            ->getJson(route('driver.trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.estimate_is_approximate', true)
            ->assertJsonPath('data.predicted_seconds', null);
    }

    #[Test]
    public function the_answer_has_no_rider_name_email_or_id(): void
    {
        $trip = Trip::factory()->requested()->create();

        $this->withToken($this->tokenFor($this->driver(), Channel::DriverApp))
            ->getJson(route('driver.trips.show', $trip))
            ->assertOk()
            ->assertJsonMissingPath('data.rider')
            ->assertJsonMissingPath('data.rider_id')
            ->assertJsonMissing(['name' => $trip->rider->name])
            ->assertJsonMissing(['email' => $trip->rider->email]);
    }

    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function the_driver_views_their_own_trip_at_every_status_with_the_rider(string $state): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->{$state}()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', $trip->status->value)
            ->assertJsonPath('data.rider.data', [
                'id' => $trip->rider_id,
                'name' => $trip->rider->name,
                'profile_picture' => $trip->rider->profile_picture->url(),
            ])
            ->assertJsonMissingPath('data.driver');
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
    public function another_drivers_trip_that_is_not_requested_gives_the_same_not_found_as_a_missing_trip(string $state): void
    {
        config(['app.debug' => false]);
        $trip = Trip::factory()->{$state}()->create();
        $missingId = $trip->id + 1;
        $token = $this->tokenFor($this->driver(), Channel::DriverApp);

        $this->withToken($token)
            ->getJson(route('driver.trips.show', $trip))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$trip->id}"]);

        $this->withToken($token)
            ->getJson(route('driver.trips.show', $missingId))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$missingId}"]);
    }

    #[Test]
    public function a_trip_id_that_is_not_a_number_gives_not_found(): void
    {
        $this->withToken($this->tokenFor($this->driver(), Channel::DriverApp))
            ->getJson(route('driver.trips.show', 'abc'))
            ->assertNotFound();
    }

    #[Test]
    public function a_user_with_both_roles_sees_their_own_requested_trip(): void
    {
        $driver = GrantRole::make()->handle($this->driver(), Role::Rider);
        $trip = Trip::factory()->for($driver, 'rider')->requested()->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id);
    }

    #[Test]
    public function a_driver_with_no_driver_profile_is_forbidden(): void
    {
        $driver = $this->userWithRole(Role::Driver);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.trips.show', Trip::factory()->create()))
            ->assertForbidden()
            ->assertJsonPath('message', (new NoDriverProfileException)->getMessage());
    }

    #[Test]
    public function a_driver_with_an_expired_licence_is_forbidden(): void
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create(['licence_expires_at' => '2027-03-09']);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.trips.show', Trip::factory()->create()))
            ->assertForbidden()
            ->assertJsonPath('message', (new DriverLicenceExpiredException)->getMessage());
    }

    #[Test]
    public function a_rider_is_forbidden(): void
    {
        $rider = $this->userWithRole(Role::Rider);

        $this->withToken($this->tokenFor($rider, Channel::DriverApp))
            ->getJson(route('driver.trips.show', Trip::factory()->create()))
            ->assertForbidden();
    }

    #[Test]
    public function a_drivers_user_app_token_is_forbidden(): void
    {
        $this->withToken($this->tokenFor($this->driver(), Channel::UserApp))
            ->getJson(route('driver.trips.show', Trip::factory()->create()))
            ->assertForbidden();
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $this->getJson(route('driver.trips.show', Trip::factory()->create()))->assertUnauthorized();
    }
}
