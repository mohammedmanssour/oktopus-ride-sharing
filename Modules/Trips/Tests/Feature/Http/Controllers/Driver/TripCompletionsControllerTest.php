<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers\Driver;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Modules\Cities\Models\Tariff;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Drivers\Tests\Support\CreatesActiveDrivers;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Events\TripCompleted;
use Modules\Trips\Models\Trip;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripCompletionsControllerTest extends TestCase
{
    use CreatesActiveDrivers,
        CreatesUsersWithRoles,
        RefreshDatabase;

    /**
     * TripCompleted is faked: what Billing does with it is in ChargeTripListenerTest.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
        Event::fake([TripCompleted::class]);
    }

    /**
     * Picked up at 09:45, completed at 10:00: 900 seconds.
     * 500 + 200 × 12.345 (2,469) + 50 × 900 ÷ 60 (750) = 3,719.
     */
    #[Test]
    public function the_driver_completes_a_trip_in_progress_with_its_final_fare_and_goes_back_online(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $tariff = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->create();
        $trip = Trip::factory()->inProgress()->create([
            'driver_id' => $driver->id,
            'city_id' => $tariff->city_id,
            'tariff_id' => $tariff->id,
            'distance_metres' => 12_345,
            'picked_up_at' => '2027-03-10 09:45:00',
        ]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.completed_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.final_fare', [
                'raw' => '3719',
                'decimal' => 37.19,
                'currency' => 'AED',
                'formatted' => "AED\u{00A0}37.19",
            ])
            ->assertJsonPath('data.rider.data', [
                'id' => $trip->rider_id,
                'name' => $trip->rider->name,
                'profile_picture' => $trip->rider->profile_picture->url(),
            ])
            ->assertJsonMissingPath('data.driver')
            ->assertJsonMissingPath('data.rider_id');

        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
        $this->assertSame(DriverStatus::Online, $driver->fresh()->currentStatus()->status);
    }

    /**
     * Done when: a trip cannot go from requested to completed in one call.
     */
    #[Test]
    public function a_completion_dispatches_trip_completed_once_with_the_trip(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $trip = Trip::factory()->inProgress()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertOk();

        Event::assertDispatchedTimes(TripCompleted::class, 1);
        Event::assertDispatched(TripCompleted::class, fn (TripCompleted $event): bool => $event->trip->is($trip)
            && $event->trip->status === TripStatus::Completed
            && (bool) $event->trip->final_fare);
    }

    #[Test]
    public function a_refused_completion_dispatches_nothing(): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->enRoute()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertConflict();

        Event::assertNotDispatched(TripCompleted::class);
    }

    #[Test]
    public function a_requested_trip_cannot_complete_in_one_call(): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->requested()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', 'This trip cannot move to completed now.');

        $this->assertSame(TripStatus::Requested, $trip->fresh()->status);
    }

    /**
     * A trip cannot skip a step or move back.
     */
    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_that_is_not_in_progress_gives_409(string $state): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->{$state}()->create(['driver_id' => $driver->id]);
        $before = $trip->fresh()->getAttributes();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertConflict()
            ->assertJsonPath('message', 'This trip cannot move to completed now.');

        $this->assertSame($before, $trip->fresh()->getAttributes());
    }

    /**
     * The same answer as a missing trip, so it does not tell whether the trip exists.
     */
    #[Test]
    public function another_driver_gets_the_same_not_found_as_a_missing_trip(): void
    {
        config(['app.debug' => false]);
        $trip = Trip::factory()->inProgress()->create();
        $missingId = $trip->id + 1;
        $token = $this->tokenFor($this->driver(), Channel::DriverApp);

        $this->withToken($token)
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$trip->id}"]);

        $this->withToken($token)
            ->postJson(route('driver.trips.completion.store', $missingId))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$missingId}"]);

        $this->assertSame(TripStatus::InProgress, $trip->fresh()->status);
    }

    #[Test]
    public function the_rider_of_the_trip_gets_not_found(): void
    {
        $rider = GrantRole::make()->handle($this->driver(), Role::Rider);
        $trip = Trip::factory()->for($rider, 'rider')->inProgress()->create();

        $this->withToken($this->tokenFor($rider, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertNotFound();

        $this->assertSame(TripStatus::InProgress, $trip->fresh()->status);
    }

    /**
     * The licence expired after the match: the driver still finishes the trip they have.
     */
    #[Test]
    public function a_driver_whose_licence_expired_still_completes(): void
    {
        $driver = $this->driverWithAnExpiredLicence();
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $trip = Trip::factory()->inProgress()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertOk();

        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
        $this->assertSame(DriverStatus::Online, $driver->fresh()->currentStatus()->status);
    }

    #[Test]
    public function a_drivers_user_app_token_is_forbidden(): void
    {
        $driver = $this->driver();
        $trip = Trip::factory()->inProgress()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::UserApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertForbidden();

        $this->assertSame(TripStatus::InProgress, $trip->fresh()->status);
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $trip = Trip::factory()->inProgress()->create();

        $this->postJson(route('driver.trips.completion.store', $trip))->assertUnauthorized();

        $this->assertSame(TripStatus::InProgress, $trip->fresh()->status);
    }

    private function driverWithAnExpiredLicence(): User
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create(['licence_expires_at' => '2027-03-09']);

        return $driver;
    }
}
