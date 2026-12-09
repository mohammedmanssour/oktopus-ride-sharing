<?php

namespace Modules\Trips\Tests\Feature\Http\Controllers;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Mockery;
use Modules\Billing\Models\Payment;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Drivers\Models\DriverApplication;
use Modules\Shared\Support\Money;
use Modules\Trips\Actions\CancelTripNoDriverAccepted;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Events\TripRequested;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Exceptions\OpenTripExistsException;
use Modules\Trips\Exceptions\TripDistanceOutOfRangeException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Support\FakesMapsProvider;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use Modules\Users\Tests\Support\StartsNextRequest;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class TripsControllerTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
        CreatesUsersWithRoles,
        FakesMapsProvider,
        RefreshDatabase,
        StartsNextRequest;

    /**
     * The delayed CheckTripWasAcceptedListener is faked: on the sync test queue it would run at once and cancel
     * the trip under test. It has its own tests.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
        Queue::fake([CallQueuedListener::class]);
    }

    /**
     * 500 + 200 × 12.345 (2,469) + 50 × 900 ÷ 60 (750) = 3,719.
     */
    #[Test]
    public function a_rider_requests_a_trip_and_gets_it_with_its_journey_and_its_estimate(): void
    {
        $rider = $this->riderWithPaymentMethod();
        $city = City::factory()->create(['name' => 'Dubai']);
        Tariff::factory()->for($city)->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->current()->create();
        $this->fakeMapsProvider()->returns(metres: 12_345, seconds: 900);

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
            'distance_metres' => 12_345,
            'predicted_seconds' => 900,
            'estimate' => [
                'raw' => '3719',
                'decimal' => 37.19,
                'currency' => 'AED',
                'formatted' => "AED\u{00A0}37.19",
            ],
            'estimate_is_approximate' => false,
            'matched_at' => null,
            'departed_at' => null,
            'picked_up_at' => null,
            'completed_at' => null,
            'final_fare' => null,
            'is_fully_paid' => false,
            'is_partially_paid' => false,
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'created_at' => '2027-03-10T10:00:00.000000Z',
        ]]);
        $response->assertJsonMissingPath('data.rider');

        $this->assertSame($rider->id, $trip->rider_id);
        $this->assertSame($city->refresh()->current_tariff_id, $trip->tariff_id);
        $this->assertSame(TripStatus::Requested, $trip->status);
        $this->assertSame(12_345, $trip->distance_metres);
        $this->assertSame(900, $trip->predicted_seconds);
        $this->assertSame('AED', $trip->currency);
        $this->assertSame('3719', $trip->estimate->getAmount());
        $this->assertFalse($trip->estimate_is_approximate);
    }

    #[Test]
    public function a_tariff_change_after_the_request_leaves_the_trip_and_its_answer_unchanged(): void
    {
        $city = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 0, minimumFare: 1000)->current()->create()->city;
        $this->fakeMapsProvider()->returns(metres: 12_345, seconds: 900);
        $answer = $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
            ->assertCreated()
            ->json();
        $pricedWith = $city->current_tariff_id;

        Tariff::factory()->for($city)->fares(baseFare: 900, perKmFare: 400, perMinuteFare: 0, minimumFare: 2000)->current()->create();

        $trip = Trip::query()->sole();
        $this->assertSame($pricedWith, $trip->tariff_id);
        $this->assertSame('2969', $trip->estimate->getAmount());
        $this->assertSame($answer, TestResponse::fromBaseResponse(fractal()->item($trip)->transformWith(Trip::transformer())->respond())->json());
    }

    #[Test]
    public function a_road_shorter_than_100_metres_returns_422_and_writes_no_row(): void
    {
        $this->fakeMapsProvider()->returns(metres: 50, seconds: 20);

        $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.00045))
            ->assertUnprocessable()
            ->assertJsonPath('message', (new TripDistanceOutOfRangeException)->getMessage());

        $this->assertSame(0, Trip::query()->count());
    }

    /**
     * The straight line to latitude 0.111 is 12,343 metres. 500 + 200 × 12.343 (2,469) = 2,969.
     */
    #[Test]
    #[TestWith(['fails'])]
    #[TestWith(['timesOut'])]
    public function when_the_maps_provider_gives_no_journey_the_rider_gets_the_trip_with_an_approximate_estimate(string $failure): void
    {
        $city = City::factory()->create(['name' => 'Dubai']);
        Tariff::factory()->for($city)->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->current()->create();
        $this->fakeMapsProvider()->{$failure}();

        $response = $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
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
            'predicted_seconds' => null,
            'estimate' => [
                'raw' => '2969',
                'decimal' => 29.69,
                'currency' => 'AED',
                'formatted' => "AED\u{00A0}29.69",
            ],
            'estimate_is_approximate' => true,
            'matched_at' => null,
            'departed_at' => null,
            'picked_up_at' => null,
            'completed_at' => null,
            'final_fare' => null,
            'is_fully_paid' => false,
            'is_partially_paid' => false,
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'created_at' => '2027-03-10T10:00:00.000000Z',
        ]]);

        $this->assertSame(12_343, $trip->distance_metres);
        $this->assertNull($trip->predicted_seconds);
        $this->assertSame('2969', $trip->estimate->getAmount());
        $this->assertTrue($trip->estimate_is_approximate);
    }

    #[Test]
    public function thirty_trip_requests_with_the_same_points_make_one_maps_provider_call(): void
    {
        $city = City::factory()->create();
        Tariff::factory()->for($city)->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->current()->create();
        $maps = $this->fakeMapsProvider()->returns(metres: 12_345, seconds: 900);

        foreach (range(1, 30) as $request) {
            $this->startNextRequest();
            $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
                ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
                ->assertCreated();
        }

        $maps->assertCalledTimes(1);
        $this->assertSame(30, Trip::query()->where([
            'distance_metres' => 12_345,
            'predicted_seconds' => 900,
            'estimate' => 3_719,
            'estimate_is_approximate' => false,
        ])->count());
    }

    #[Test]
    public function after_a_fallback_the_next_request_with_the_same_points_gets_an_exact_estimate(): void
    {
        $city = City::factory()->create();
        Tariff::factory()->for($city)->current()->create();
        $maps = $this->fakeMapsProvider()->fails();

        $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
            ->assertCreated()
            ->assertJsonPath('data.estimate_is_approximate', true);

        $maps->returns(metres: 12_345, seconds: 900);
        $this->startNextRequest();
        $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
            ->assertCreated()
            ->assertJsonPath('data.estimate_is_approximate', false)
            ->assertJsonPath('data.distance_metres', 12_345);

        $maps->assertCalledTimes(2);
    }

    #[Test]
    public function a_cache_that_fails_still_gives_the_rider_a_trip_with_an_exact_estimate(): void
    {
        Log::spy();
        $cache = Mockery::mock(Repository::class);
        $cache->allows('get')->andThrow(new RuntimeException('Connection refused'));
        $cache->allows('put')->andThrow(new RuntimeException('Connection refused'));
        $this->app->instance(Repository::class, $cache);
        $city = City::factory()->create();
        Tariff::factory()->for($city)->current()->create();
        $this->fakeMapsProvider()->returns(metres: 12_345, seconds: 900);

        $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
            ->assertCreated()
            ->assertJsonPath('data.estimate_is_approximate', false)
            ->assertJsonPath('data.distance_metres', 12_345);

        Log::shouldHaveReceived('warning')->twice()->withArgs(fn (string $message): bool => str_starts_with($message, 'The journey cache failed'));
    }

    #[Test]
    public function no_road_between_the_points_returns_422_and_writes_no_row(): void
    {
        $this->fakeMapsProvider()->findsNoRoad();

        $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertUnprocessable()
            ->assertJsonPath('message', (new NoRoadJourneyException)->getMessage());

        $this->assertSame(0, Trip::query()->count());
    }

    #[Test]
    public function a_rider_without_a_payment_method_gets_422_and_the_maps_provider_is_not_called(): void
    {
        $maps = $this->fakeMapsProvider();

        $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Add a payment method before you request a trip.');

        $maps->assertCalledTimes(0);
        $this->assertSame(0, Trip::query()->count());
    }

    #[Test]
    public function a_rider_with_an_unpaid_trip_gets_422_and_the_maps_provider_is_not_called(): void
    {
        $maps = $this->fakeMapsProvider();
        $rider = $this->riderWithPaymentMethod();
        Trip::factory()->for($rider, 'rider')->completed()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Pay for your last trip before you request a new trip.');

        $maps->assertCalledTimes(0);
        $this->assertSame(1, Trip::query()->count());
    }

    #[Test]
    public function a_trip_request_dispatches_trip_requested_once_with_the_new_trip(): void
    {
        Event::fake([TripRequested::class]);
        $city = Tariff::factory()->current()->create()->city;

        $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload($city, dropoffLatitude: 0.111))
            ->assertCreated();

        Event::assertDispatchedTimes(TripRequested::class, 1);
        Event::assertDispatched(TripRequested::class, fn (TripRequested $event): bool => $event->trip->is(Trip::query()->sole()));
    }

    #[Test]
    public function a_refused_trip_request_dispatches_nothing(): void
    {
        Event::fake([TripRequested::class]);
        $rider = User::factory()->create();
        Trip::factory()->for($rider, 'rider')->requested()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertConflict();

        Event::assertNotDispatched(TripRequested::class);
    }

    /**
     * The rider has no payment method either: the open trip is checked first.
     */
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

    /**
     * Open point 17: a user is never in two open trips at once. The check comes before the payment method check,
     * so this user, who has no payment method, gets the 409.
     */
    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    public function the_driver_of_an_open_trip_gets_409_and_no_row_is_written(string $state): void
    {
        $driver = User::factory()->create();
        Trip::factory()->{$state}()->create(['driver_id' => $driver->id]);
        $maps = $this->fakeMapsProvider();

        $this->withToken($this->tokenFor($driver, Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertConflict()
            ->assertJsonPath('message', 'You have an open trip as a driver.');

        $maps->assertCalledTimes(0);
        $this->assertSame(1, Trip::query()->count());
    }

    /**
     * The driver completed a newer trip, then accepted an older requested one: the latest trip they drive is
     * the one matched last, not the one with the highest id.
     */
    #[Test]
    public function the_driver_of_an_older_trip_matched_after_a_newer_completed_one_gets_409(): void
    {
        $driver = User::factory()->create();
        $older = Trip::factory()->matched()->create(['driver_id' => $driver->id, 'matched_at' => '2027-03-10 09:50:00']);
        Trip::factory()->completed()->create(['driver_id' => $driver->id, 'matched_at' => '2027-03-10 09:20:00']);
        $this->assertGreaterThan($older->id, Trip::query()->max('id'));

        $this->withToken($this->tokenFor($driver, Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertConflict()
            ->assertJsonPath('message', 'You have an open trip as a driver.');
    }

    #[Test]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_user_whose_driven_trip_ended_requests_a_trip(string $state): void
    {
        $user = $this->riderWithPaymentMethod();
        Trip::factory()->{$state}()->create(['driver_id' => $user->id]);

        $this->withToken($this->tokenFor($user, Channel::UserApp))
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertCreated();

        $this->assertSame(1, $user->trips()->count());
    }

    #[Test]
    public function a_city_with_no_current_tariff_gives_not_found_and_no_row_is_written(): void
    {
        $city = City::factory()->create();
        City::query()->whereKey($city->id)->update(['current_tariff_id' => null]);

        $this->withToken($this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp))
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

    #[Test]
    public function the_rider_lists_only_their_own_trips_newest_first(): void
    {
        $rider = User::factory()->create();
        $oldest = Trip::factory()->cancelled()->for($rider, 'rider')->create();
        $middle = Trip::factory()->paid()->for($rider, 'rider')->create();
        $newest = Trip::factory()->requested()->for($rider, 'rider')->create();
        Trip::factory()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.index'))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $newest->id)
            ->assertJsonPath('data.1.id', $middle->id)
            ->assertJsonPath('data.1.is_fully_paid', true)
            ->assertJsonPath('data.1.city.data.id', $middle->city_id)
            ->assertJsonPath('data.1.payments.data.0.status', 'succeeded')
            ->assertJsonMissingPath('data.1.payments.data.0.provider_reference_id')
            ->assertJsonPath('data.2.id', $oldest->id)
            ->assertJsonPath('data.2.payments.data', [])
            ->assertJsonMissingPath('data.0.driver');
    }

    #[Test]
    public function the_list_with_a_status_shows_only_the_trips_at_that_status(): void
    {
        $rider = User::factory()->create();
        Trip::factory()->cancelled()->for($rider, 'rider')->create();
        $completed = Trip::factory()->completed()->for($rider, 'rider')->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.index', ['status' => 'completed']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $completed->id)
            ->assertJsonPath('meta.pagination.total', 1);
    }

    #[Test]
    #[TestWith(['paid'])]
    #[TestWith([''])]
    public function the_list_with_a_status_that_is_not_a_trip_status_gets_422(string $status): void
    {
        $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->getJson(route('trips.index', ['status' => $status]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    #[Test]
    public function the_list_shows_20_trips_for_each_page(): void
    {
        $rider = User::factory()->create();
        $city = City::factory()->create();
        $trips = Trip::factory()->cancelled()->count(21)->for($rider, 'rider')->for($city)->create();
        $token = $this->tokenFor($rider, Channel::UserApp);

        $this->withToken($token)
            ->getJson(route('trips.index'))
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.id', $trips->last()->id)
            ->assertJsonPath('meta.pagination.total', 21)
            ->assertJsonPath('meta.pagination.per_page', 20)
            ->assertJsonPath('meta.pagination.total_pages', 2);

        $this->withToken($token)
            ->getJson(route('trips.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $trips->first()->id)
            ->assertJsonPath('meta.pagination.current_page', 2);
    }

    #[Test]
    public function the_list_runs_the_same_number_of_queries_for_one_trip_and_for_six(): void
    {
        $rider = User::factory()->create();
        Trip::factory()->paid()->for($rider, 'rider')->create();
        $token = $this->tokenFor($rider, Channel::UserApp);

        $queriesForOneTrip = $this->countQueries(fn () => $this->withToken($token)->getJson(route('trips.index'))->assertJsonCount(1, 'data'));

        Trip::factory()->paid()->count(5)->for($rider, 'rider')->create();
        $token = $this->tokenFor($rider, Channel::UserApp);

        $queriesForSixTrips = $this->countQueries(fn () => $this->withToken($token)->getJson(route('trips.index'))->assertJsonCount(6, 'data'));

        $this->assertSame($queriesForOneTrip, $queriesForSixTrips);
    }

    #[Test]
    public function a_guest_listing_trips_is_unauthenticated(): void
    {
        $this->getJson(route('trips.index'))->assertUnauthorized();
    }

    #[Test]
    #[TestWith([Channel::DriverApp, Role::Driver])]
    #[TestWith([Channel::AdminPanel, Role::Admin])]
    public function a_driver_app_or_admin_panel_token_listing_trips_is_forbidden(Channel $channel, Role $role): void
    {
        $this->withToken($this->tokenFor($this->userWithRole($role), $channel))
            ->getJson(route('trips.index'))
            ->assertForbidden();
    }

    /**
     * The view adds the driver include, empty until the match; the request has no include.
     */
    #[Test]
    public function the_rider_views_their_trip_with_the_same_answer_as_the_request_and_no_driver(): void
    {
        $token = $this->tokenFor($this->riderWithPaymentMethod(), Channel::UserApp);
        $requested = $this->withToken($token)
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertCreated()
            ->json();
        $requested['data']['driver'] = ['data' => []];
        $requested['data']['payments'] = ['data' => []];

        $this->withToken($token)
            ->getJson(route('trips.show', $requested['data']['id']))
            ->assertOk()
            ->assertExactJson($requested);
    }

    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function the_rider_views_their_trip_at_every_status(string $state): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->{$state}()->create();

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.status', $trip->status->value)
            ->assertJsonPath('data.estimate.raw', $trip->estimate->getAmount())
            ->assertJsonMissingPath('data.rider');
    }

    #[Test]
    public function the_rider_views_their_trip_with_the_name_the_picture_and_the_vehicle_plate_of_the_driver(): void
    {
        $rider = User::factory()->create();
        $driver = User::factory()->create(['name' => 'Omar Said', 'profile_picture' => 'profiles/omar.png']);
        DriverApplication::factory()->for($driver)->approved()->create(['vehicle_plate' => 'DXB 4521']);
        $trip = Trip::factory()->for($rider, 'rider')->enRoute()->create(['driver_id' => $driver->id]);

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.driver.data', [
                'id' => $driver->id,
                'name' => 'Omar Said',
                'profile_picture' => url('storage/profiles/omar.png'),
                'vehicle_plate' => 'DXB 4521',
            ]);
    }

    #[Test]
    public function the_rider_views_their_completed_trip_with_the_time_of_each_move_and_the_final_fare(): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->completed()->create([
            'departed_at' => '2027-03-10 09:40:00',
            'picked_up_at' => '2027-03-10 09:45:00',
            'final_fare' => Money::fromInt(3719, new Currency('AED')),
        ]);

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.departed_at', '2027-03-10T09:40:00.000000Z')
            ->assertJsonPath('data.picked_up_at', '2027-03-10T09:45:00.000000Z')
            ->assertJsonPath('data.completed_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.final_fare', [
                'raw' => '3719',
                'decimal' => 37.19,
                'currency' => 'AED',
                'formatted' => "AED\u{00A0}37.19",
            ])
            ->assertJsonPath('data.cancelled_at', null);
    }

    #[Test]
    public function the_rider_views_a_fully_paid_trip_with_its_payment_and_never_the_providers_id(): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->completed()->create(['final_fare' => Money::fromInt(3719, new Currency('AED'))]);
        $payment = Payment::factory()->succeeded()->create(['trip_id' => $trip->id, 'amount' => $trip->final_fare]);

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.is_fully_paid', true)
            ->assertJsonPath('data.is_partially_paid', false)
            ->assertJsonPath('data.payments', ['data' => [[
                'id' => $payment->id,
                'currency' => 'AED',
                'amount' => [
                    'raw' => '3719',
                    'decimal' => 37.19,
                    'currency' => 'AED',
                    'formatted' => "AED\u{00A0}37.19",
                ],
                'status' => 'succeeded',
                'created_at' => '2027-03-10T10:00:00.000000Z',
            ]]]);
    }

    #[Test]
    public function the_rider_views_a_partially_paid_trip_with_each_payment_and_its_status(): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->completed()->create(['final_fare' => Money::fromInt(3719, new Currency('AED'))]);
        Payment::factory()->succeeded()->create(['trip_id' => $trip->id, 'amount' => Money::fromInt(2500, new Currency('AED'))]);
        Payment::factory()->failed()->create(['trip_id' => $trip->id, 'amount' => Money::fromInt(1219, new Currency('AED'))]);

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.is_fully_paid', false)
            ->assertJsonPath('data.is_partially_paid', true)
            ->assertJsonPath('data.payments.data.0.status', 'succeeded')
            ->assertJsonPath('data.payments.data.1.status', 'failed');
    }

    #[Test]
    public function a_completed_trip_with_a_failed_payment_is_not_paid(): void
    {
        $rider = User::factory()->create();
        $trip = Trip::factory()->for($rider, 'rider')->completed()->create();
        Payment::factory()->failed()->create(['trip_id' => $trip->id, 'amount' => $trip->final_fare]);

        $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->getJson(route('trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.is_fully_paid', false)
            ->assertJsonPath('data.is_partially_paid', false)
            ->assertJsonPath('data.payments.data.0.status', 'failed');
    }

    #[Test]
    public function a_trip_no_driver_accepted_shows_the_reason_and_the_rider_can_request_a_new_trip(): void
    {
        $rider = $this->riderWithPaymentMethod();
        $trip = Trip::factory()->for($rider, 'rider')->requested()->create();
        CancelTripNoDriverAccepted::make()->handle($trip);
        $token = $this->tokenFor($rider, Channel::UserApp);

        $this->withToken($token)
            ->getJson(route('trips.show', $trip))
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_at', '2027-03-10T10:00:00.000000Z')
            ->assertJsonPath('data.cancellation_reason', [
                'code' => 'no_driver_accepted',
                'message' => 'No driver accepted your trip. Try again later.',
            ]);

        $this->withToken($token)
            ->postJson(route('trips.store'), $this->payload(City::factory()->create(), dropoffLatitude: 0.111))
            ->assertCreated();
    }

    /**
     * The answer names only the requested id, so it does not tell whether the trip exists.
     */
    #[Test]
    public function another_users_trip_and_a_missing_trip_give_the_same_not_found(): void
    {
        config(['app.debug' => false]);
        $othersTrip = Trip::factory()->create();
        $missingId = $othersTrip->id + 1;
        $token = $this->tokenFor(User::factory()->create(), Channel::UserApp);

        $this->withToken($token)
            ->getJson(route('trips.show', $othersTrip))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$othersTrip->id}"]);

        $this->withToken($token)
            ->getJson(route('trips.show', $missingId))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No query results for model ['.Trip::class."] {$missingId}"]);
    }

    #[Test]
    public function a_trip_id_that_is_not_a_number_gives_not_found(): void
    {
        $this->withToken($this->tokenFor(User::factory()->create(), Channel::UserApp))
            ->getJson(route('trips.show', 'abc'))
            ->assertNotFound();
    }

    #[Test]
    public function a_guest_viewing_a_trip_is_unauthenticated(): void
    {
        $this->getJson(route('trips.show', Trip::factory()->create()))->assertUnauthorized();
    }

    #[Test]
    #[TestWith([Channel::DriverApp, Role::Driver])]
    #[TestWith([Channel::AdminPanel, Role::Admin])]
    public function a_driver_app_or_admin_panel_token_viewing_their_own_trip_is_forbidden(Channel $channel, Role $role): void
    {
        $user = $this->userWithRole($role);
        $trip = Trip::factory()->for($user, 'rider')->create();

        $this->withToken($this->tokenFor($user, $channel))
            ->getJson(route('trips.show', $trip))
            ->assertForbidden();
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
