<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\OpenTripExistsException;
use Modules\Trips\Exceptions\TripDistanceOutOfRangeException;
use Modules\Trips\Models\Trip;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripsControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    /**
     * 0.111 degrees of latitude is 12,342.64 m, so 12,343 m; 200 × 12.343 = 2,468.6 rounds to 2,469, plus the base fare of 500.
     */
    #[Test]
    public function a_rider_requests_a_trip_and_gets_it_with_its_estimate(): void
    {
        $rider = User::factory()->create();
        $city = City::factory()->create(['name' => 'Dubai']);
        Tariff::factory()->for($city)->fares(baseFare: 500, perKmFare: 200, minimumFare: 1000)->current()->create();

        $response = $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
            ->assertCreated();

        $trip = Trip::query()->sole();
        $response->assertExactJson(['data' => [
            'id' => $trip->id,
            'status' => 'requested',
            'city' => ['data' => ['id' => $city->id, 'name' => 'Dubai', 'created_at' => '2027-03-10T10:00:00.000000Z']],
            'pickup' => ['latitude' => 0, 'longitude' => 0],
            'dropoff' => ['latitude' => 0.111, 'longitude' => 0],
            'distance_metres' => 12_343,
            'estimate' => [
                'raw' => '2969',
                'decimal' => 29.69,
                'currency' => 'AED',
                'formatted' => "AED\u{00A0}29.69",
            ],
            'created_at' => '2027-03-10T10:00:00.000000Z',
        ]]);
        $response->assertJsonMissingPath('data.rider');

        $this->assertSame($rider->id, $trip->rider_id);
        $this->assertSame($city->refresh()->current_tariff_id, $trip->tariff_id);
        $this->assertSame(TripStatus::Requested, $trip->status);
        $this->assertSame(12_343, $trip->distance_metres);
        $this->assertSame('AED', $trip->currency);
        $this->assertSame('2969', $trip->estimate->getAmount());
    }

    #[Test]
    public function a_tariff_change_after_the_request_leaves_the_trip_and_its_answer_unchanged(): void
    {
        $city = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, minimumFare: 1000)->current()->create()->city;
        $answer = $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
            ->assertCreated()
            ->json();
        $pricedWith = $city->current_tariff_id;

        Tariff::factory()->for($city)->fares(baseFare: 900, perKmFare: 400, minimumFare: 2000)->current()->create();

        $trip = Trip::query()->sole();
        $this->assertSame($pricedWith, $trip->tariff_id);
        $this->assertSame('2969', $trip->estimate->getAmount());
        $this->assertSame($answer, TestResponse::fromBaseResponse(fractal()->item($trip)->transformWith(Trip::transformer())->respond())->json());
    }

    #[Test]
    public function a_trip_shorter_than_100_metres_is_refused_and_writes_no_row(): void
    {
        $city = City::factory()->create();

        $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.00045))
            ->assertUnprocessable()
            ->assertJsonPath('message', (new TripDistanceOutOfRangeException)->getMessage());

        $this->assertSame(0, Trip::query()->count());
    }

    #[Test]
    public function a_rider_with_an_open_trip_gets_a_conflict_and_no_row_is_written(): void
    {
        $rider = User::factory()->create();
        Trip::factory()->for($rider, 'rider')->matched()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertConflict()
            ->assertJsonPath('message', (new OpenTripExistsException)->getMessage());

        $this->assertSame(1, Trip::query()->count());
    }

    #[Test]
    public function a_city_with_no_current_tariff_gives_not_found_and_no_row_is_written(): void
    {
        $city = City::factory()->create();
        City::query()->whereKey($city->id)->update(['current_tariff_id' => null]);

        $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
            ->assertNotFound();

        $this->assertSame(0, Trip::query()->count());
    }

    #[Test]
    public function an_invalid_request_gets_validation_errors(): void
    {
        $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->postJson(route('trips.store'), ['city_id' => 999_999, 'pickup' => ['latitude' => 91, 'longitude' => 0]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city_id', 'pickup.latitude', 'dropoff.latitude', 'dropoff.longitude']);

        $this->assertSame(0, Trip::query()->count());
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $this->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertUnauthorized();
    }

    #[Test]
    #[TestWith([Channel::DriverApp, Role::Driver])]
    #[TestWith([Channel::AdminPanel, Role::Admin])]
    public function a_driver_app_or_admin_panel_token_is_forbidden(Channel $channel, Role $role): void
    {
        $user = $this->userWithRole($role);

        $this->withToken($this->tokenFor($user, $channel))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertForbidden();

        $this->assertSame(0, Trip::query()->count());
    }

    /**
     * A trip along the meridian from (0, 0).
     *
     * @return array<string, mixed>
     */
    private function payload(City $city, float $dropoffLatitude): array
    {
        return [
            'city_id' => $city->id,
            'pickup' => ['latitude' => 0, 'longitude' => 0],
            'dropoff' => ['latitude' => $dropoffLatitude, 'longitude' => 0],
        ];
    }
}
