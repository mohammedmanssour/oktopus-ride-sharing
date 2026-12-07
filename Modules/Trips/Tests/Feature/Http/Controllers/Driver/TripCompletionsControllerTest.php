<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers\Driver;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Billing\Models\LedgerEntry;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Cities\Models\Tariff;
use Modules\Drivers\Enums\DriverStatus;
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
use Modules\Users\Tests\Support\StartsNextRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripCompletionsControllerTest extends TestCase
{
    use CreatesActiveDrivers,
        CreatesRidersWithPaymentMethods,
        CreatesUsersWithRoles,
        FakesPaymentProvider,
        RefreshDatabase,
        StartsNextRequest;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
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
     * The completion never depends on the payment: the driver gets the same answer for a payment that
     * succeeded, a declined card and a provider timeout. The answer holds no payment.
     */
    #[Test]
    #[TestWith(['succeeds', 'succeeded', null])]
    #[TestWith(['declines', 'failed', 'card_declined'])]
    #[TestWith(['timesOut', 'pending', null])]
    public function the_driver_completes_the_trip_whatever_the_payment_provider_answers(string $provider, string $status, ?string $failureCode): void
    {
        $payments = $this->fakePaymentProvider()->payments();
        $provider === 'succeeds' ?: $payments->{$provider}();
        $driver = $this->driver();
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $trip = Trip::factory()->inProgress()->for($this->riderWithPaymentMethod(), 'rider')->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonMissingPath('data.payment');

        $this->assertSame(DriverStatus::Online, $driver->fresh()->currentStatus()->status);
        $payment = LedgerEntry::query()->sole();
        $this->assertSame($trip->id, $payment->trip_id);
        $this->assertSame($status, $payment->status->value);
        $this->assertSame($failureCode, $payment->failure_code);
        $this->assertTrue($payment->amount->equals($trip->fresh()->final_fare));
    }

    /**
     * Done when: a completed trip has one payment in the ledger, and the rider sees it on the trip; a trip
     * with a declined card still completes, and its rider cannot request a new trip.
     */
    #[Test]
    public function after_a_declined_card_the_rider_sees_the_failed_payment_and_cannot_request_a_trip(): void
    {
        $this->fakePaymentProvider()->payments()->declines('insufficient_funds');
        $driver = $this->driver();
        DriverStatusChange::factory()->for($driver)->busy()->create();
        $rider = $this->riderWithPaymentMethod();
        $trip = Trip::factory()->inProgress()->for($rider, 'rider')->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip))
            ->assertOk();

        $this->startNextRequest();
        $riderToken = $this->tokenFor($rider, Channel::UserApp);
        $this->withToken($riderToken)
            ->getJson(route('trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.payment.data.status', 'failed')
            ->assertJsonPath('data.payment.data.failure_code', 'insufficient_funds')
            ->assertJsonPath('data.payment.data.amount.raw', $trip->fresh()->final_fare->getAmount());

        $this->startNextRequest();
        $this->withToken($riderToken)
            ->postJson(route('trips.store'), [
                'city_id' => $trip->city_id,
                'pickup' => ['latitude' => 25.2048, 'longitude' => 55.2708],
                'dropoff' => ['latitude' => 25.1972, 'longitude' => 55.2744],
            ])
            ->assertConflict()
            ->assertJsonPath('message', 'You have an unpaid trip.');
    }

    /**
     * Done when: a trip cannot go from requested to completed in one call.
     */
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
