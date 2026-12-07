<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Models\DriverPosition;
use Modules\Trips\Models\Trip;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripDriverPositionsControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    public function the_rider_views_the_newest_position_of_the_driver_of_their_open_trip(string $state): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->{$state}()->create();
        DriverPosition::factory()->for($trip->driver)->create(['latitude' => 25.1, 'longitude' => 55.1, 'created_at' => '2027-03-10 09:59:40']);
        DriverPosition::factory()->for($trip->driver)->create(['latitude' => 25.2, 'longitude' => 55.2, 'created_at' => '2027-03-10 09:59:50']);

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.driver-position.show', $trip))
            ->assertOk()
            ->assertExactJson(['data' => [
                'latitude' => 25.2,
                'longitude' => 55.2,
                'created_at' => '2027-03-10T09:59:50.000000Z',
                'is_stale' => false,
            ]]);
    }

    /**
     * A position received more than 30 seconds ago is stale.
     */
    #[Test]
    public function a_position_older_than_30_seconds_is_marked_stale(): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->enRoute()->create();
        DriverPosition::factory()->for($trip->driver)->create(['created_at' => '2027-03-10 09:59:29']);

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.driver-position.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.is_stale', true);
    }

    /**
     * The rider sees the position only while the driver is on the way or driving them.
     */
    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_that_is_not_matched_en_route_or_in_progress_gives_not_found(string $state): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->{$state}()->create(['driver_id' => User::factory()]);
        DriverPosition::factory()->for($trip->driver)->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.driver-position.show', $trip))
            ->assertNotFound();
    }

    #[Test]
    public function a_driver_who_never_sent_a_position_gives_not_found(): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->matched()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.driver-position.show', $trip))
            ->assertNotFound();
    }

    /**
     * Done when: a third user cannot read the position. The answer is the same as for a missing trip.
     */
    #[Test]
    public function another_users_trip_gives_the_same_not_found_as_a_missing_trip(): void
    {
        config(['app.debug' => false]);
        $trip = Trip::factory()->enRoute()->create();
        DriverPosition::factory()->for($trip->driver)->create();
        $missingId = $trip->id + 1;
        $token = $this->tokenFor(User::factory()->create(), Channel::UserApp);

        $this->withToken($token)
            ->getJson(route('trips.driver-position.show', $trip))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$trip->id}"]);

        $this->withToken($token)
            ->getJson(route('trips.driver-position.show', $missingId))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$missingId}"]);
    }

    #[Test]
    public function a_driver_app_token_is_forbidden(): void
    {
        $rider = $this->userWithRole(Role::Driver);
        $trip = Trip::factory()->for($rider, 'rider')->enRoute()->create();

        $this->withToken($this->tokenFor($rider, Channel::DriverApp))
            ->getJson(route('trips.driver-position.show', $trip))
            ->assertForbidden();
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $this->getJson(route('trips.driver-position.show', Trip::factory()->enRoute()->create()))->assertUnauthorized();
    }
}
