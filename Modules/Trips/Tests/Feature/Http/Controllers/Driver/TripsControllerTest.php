<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers\Driver;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
use Modules\Users\Tests\Support\StartsNextRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripsControllerTest extends TestCase
{
    use CreatesActiveDrivers,
        CreatesUsersWithRoles,
        RefreshDatabase,
        StartsNextRequest;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function the_driver_lists_only_the_trips_they_accepted_newest_first_with_the_rider(): void
    {
        $driver = $this->driver();
        $oldest = Trip::factory()->completed()->create(['driver_id' => $driver->id]);
        $newest = Trip::factory()->matched()->create(['driver_id' => $driver->id]);
        Trip::factory()->completed()->create();
        Trip::factory()->requested()->create();
        Trip::factory()->requested()->create(['rider_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.trips.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newest->id)
            ->assertJsonPath('data.0.rider.data.id', $newest->rider_id)
            ->assertJsonPath('data.0.city.data.id', $newest->city_id)
            ->assertJsonPath('data.1.id', $oldest->id)
            ->assertJsonMissingPath('data.0.rider.data.email')
            ->assertJsonMissingPath('data.0.payments');
    }

    #[Test]
    public function the_list_with_a_status_shows_only_the_trips_at_that_status(): void
    {
        $driver = $this->driver();
        Trip::factory()->cancelled()->create(['driver_id' => $driver->id]);
        $completed = Trip::factory()->completed()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.trips.index', ['status' => 'completed']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $completed->id)
            ->assertJsonPath('meta.pagination.total', 1);
    }

    #[Test]
    public function the_list_with_a_status_that_is_not_a_trip_status_gets_422(): void
    {
        $this->withToken($this->tokenFor($this->driver(), Channel::DriverApp))
            ->getJson(route('driver.trips.index', ['status' => 'paid']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    #[Test]
    public function the_list_shows_20_trips_for_each_page(): void
    {
        $driver = $this->driver();
        $trips = Trip::factory()->completed()->count(21)->create(['driver_id' => $driver->id]);
        $token = $this->tokenFor($driver, Channel::DriverApp);

        $this->withToken($token)
            ->getJson(route('driver.trips.index'))
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.id', $trips->last()->id)
            ->assertJsonPath('meta.pagination.total', 21)
            ->assertJsonPath('meta.pagination.per_page', 20)
            ->assertJsonPath('meta.pagination.total_pages', 2);

        $this->withToken($token)
            ->getJson(route('driver.trips.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $trips->first()->id)
            ->assertJsonPath('meta.pagination.current_page', 2);
    }

    #[Test]
    public function the_list_runs_the_same_number_of_queries_for_one_trip_and_for_six(): void
    {
        $driver = $this->driver();
        Trip::factory()->paid()->create(['driver_id' => $driver->id]);
        $token = $this->tokenFor($driver, Channel::DriverApp);

        $queriesForOneTrip = $this->countQueries(fn () => $this->withToken($token)->getJson(route('driver.trips.index'))->assertJsonCount(1, 'data'));

        Trip::factory()->paid()->count(5)->create(['driver_id' => $driver->id]);
        $token = $this->tokenFor($driver, Channel::DriverApp);

        $queriesForSixTrips = $this->countQueries(fn () => $this->withToken($token)->getJson(route('driver.trips.index'))->assertJsonCount(6, 'data'));

        $this->assertSame($queriesForOneTrip, $queriesForSixTrips);
    }

    #[Test]
    public function a_driver_with_an_expired_licence_still_lists_their_trips(): void
    {
        $driver = $this->driver();
        Trip::factory()->completed()->create(['driver_id' => $driver->id]);
        $token = $this->tokenFor($driver, Channel::DriverApp);
        $this->travel(5)->years();

        $this->withToken($token)
            ->getJson(route('driver.trips.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function a_rider_a_user_app_token_and_a_guest_cannot_list_a_drivers_trips(): void
    {
        $this->getJson(route('driver.trips.index'))->assertUnauthorized();

        $this->startNextRequest();
        $this->withToken($this->tokenFor($this->driver(), Channel::UserApp))
            ->getJson(route('driver.trips.index'))
            ->assertForbidden();

        $this->startNextRequest();
        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::DriverApp))
            ->getJson(route('driver.trips.index'))
            ->assertForbidden();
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

    private function countQueries(callable $callback): int
    {
        $this->startNextRequest();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
