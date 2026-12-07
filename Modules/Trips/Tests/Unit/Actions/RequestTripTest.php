<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\LedgerEntry;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Support\Distance;
use Modules\Trips\Actions\RequestTrip;
use Modules\Trips\Data\TripRequestData;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\NoRoadJourneyException;
use Modules\Trips\Exceptions\OpenTripAsDriverException;
use Modules\Trips\Exceptions\OpenTripExistsException;
use Modules\Trips\Exceptions\PaymentMethodRequiredException;
use Modules\Trips\Exceptions\TripDistanceOutOfRangeException;
use Modules\Trips\Exceptions\UnpaidTripException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Support\FakesMapsProvider;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class RequestTripTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
        FakesMapsProvider,
        RefreshDatabase;

    /**
     * 500 + 200 × 12.345 (2,469) + 50 × 900 ÷ 60 (750) = 3,719.
     */
    #[Test]
    public function it_stores_one_requested_trip_priced_from_its_journey_with_the_citys_current_tariff(): void
    {
        $rider = $this->riderWithPaymentMethod();
        $city = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->current()->create()->city;
        $this->fakeMapsProvider()->returns(metres: 12_345, seconds: 900);

        $trip = RequestTrip::make()->handle($rider, $this->tripRequest($city, metres: 10_000));

        $this->assertModelIs($trip, Trip::query()->sole());
        $trip->refresh();
        $this->assertSame($rider->id, $trip->rider_id);
        $this->assertSame($city->id, $trip->city_id);
        $this->assertSame($city->current_tariff_id, $trip->tariff_id);
        $this->assertSame(TripStatus::Requested, $trip->status);
        $this->assertSame(12_345, $trip->distance_metres);
        $this->assertSame(900, $trip->predicted_seconds);
        $this->assertSame('AED', $trip->currency);
        $this->assertSame('3719', $trip->estimate->getAmount());
        $this->assertFalse($trip->estimate_is_approximate);
        $this->assertSame(0.0, $trip->pickup->latitude);
        $this->assertSame(0.0, $trip->pickup->longitude);
        $this->assertSame(0.0899322, $trip->dropoff->latitude);
        $this->assertSame(0.0, $trip->dropoff->longitude);
    }

    #[Test]
    #[TestWith([100])]
    #[TestWith([200_000])]
    public function the_road_distance_limits_are_accepted(int $metres): void
    {
        $this->fakeMapsProvider()->returns(metres: $metres, seconds: 60);

        $trip = RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), 100));

        $this->assertSame($metres, $trip->refresh()->distance_metres);
    }

    #[Test]
    #[TestWith([50])]
    #[TestWith([99])]
    #[TestWith([200_001])]
    public function a_road_shorter_than_100_metres_or_longer_than_200_kilometres_is_refused_and_writes_no_row(int $metres): void
    {
        $this->fakeMapsProvider()->returns(metres: $metres, seconds: 60);

        $this->assertRefused(
            TripDistanceOutOfRangeException::class,
            fn () => RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), 100)),
        );

        $this->assertSame(0, Trip::query()->count());
    }

    #[Test]
    public function a_straight_line_under_100_metres_with_a_road_of_100_metres_is_accepted(): void
    {
        $this->fakeMapsProvider()->returns(metres: 100, seconds: 30);

        $trip = RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), 50));

        $this->assertSame(100, $trip->refresh()->distance_metres);
    }

    /**
     * 500 + 200 × 12.345 (2,469) = 2,969: no per-minute term without a predicted duration.
     */
    #[Test]
    #[TestWith(['fails'])]
    #[TestWith(['timesOut'])]
    public function when_the_maps_provider_gives_no_journey_the_trip_is_priced_from_the_straight_line_and_marked_approximate(string $failure): void
    {
        $city = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->current()->create()->city;
        $this->fakeMapsProvider()->{$failure}();

        $trip = RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest($city, metres: 12_345));

        $this->assertModelIs($trip, Trip::query()->sole());
        $trip->refresh();
        $this->assertSame(TripStatus::Requested, $trip->status);
        $this->assertSame(12_345, $trip->distance_metres);
        $this->assertNull($trip->predicted_seconds);
        $this->assertSame('2969', $trip->estimate->getAmount());
        $this->assertTrue($trip->estimate_is_approximate);
    }

    #[Test]
    #[TestWith([100])]
    #[TestWith([200_000])]
    public function during_the_fallback_the_straight_line_limits_are_accepted(int $metres): void
    {
        $this->fakeMapsProvider()->fails();

        $trip = RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), $metres));

        $this->assertSame($metres, $trip->refresh()->distance_metres);
    }

    #[Test]
    #[TestWith([99])]
    #[TestWith([200_001])]
    public function during_the_fallback_a_straight_line_outside_the_limits_is_refused_and_writes_no_row(int $metres): void
    {
        $this->fakeMapsProvider()->fails();

        $this->assertRefused(
            TripDistanceOutOfRangeException::class,
            fn () => RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), $metres)),
        );

        $this->assertSame(0, Trip::query()->count());
    }

    #[Test]
    public function the_fallback_logs_one_warning_with_the_provider_the_reason_and_the_attempts_and_no_coordinates(): void
    {
        Log::spy();
        $this->fakeMapsProvider()->timesOut();

        RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), 1_000));

        Log::shouldHaveReceived('warning')->once()->with('The maps provider gave no journey; the trip estimate is approximate.', [
            'provider' => 'fake',
            'reason' => 'timeout',
            'http_status' => null,
            'attempts' => 2,
            'message' => 'The maps provider gave no journey: timeout after 2 attempt(s).',
        ]);
    }

    #[Test]
    public function a_journey_writes_no_log(): void
    {
        Log::spy();
        $this->fakeMapsProvider()->returns(metres: 1_300, seconds: 156);

        RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), 1_000));

        Log::shouldNotHaveReceived('warning');
    }

    #[Test]
    public function no_road_between_the_points_is_thrown_without_a_fallback_and_writes_no_row(): void
    {
        Log::spy();
        $this->fakeMapsProvider()->findsNoRoad();

        $this->assertRefused(
            NoRoadJourneyException::class,
            fn () => RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), 1_000)),
        );

        $this->assertSame(0, Trip::query()->count());
        Log::shouldNotHaveReceived('warning');
    }

    #[Test]
    public function points_outside_the_city_are_accepted(): void
    {
        $dubai = City::factory()->create(['name' => 'Dubai']);

        $trip = RequestTrip::make()->handle($this->riderWithPaymentMethod(), TripRequestData::fromArray([
            'city_id' => $dubai->id,
            'pickup' => ['latitude' => 51.5074, 'longitude' => -0.1278],
            'dropoff' => ['latitude' => 51.5155, 'longitude' => -0.0922],
        ]));

        $this->assertSame($dubai->id, $trip->city_id);
    }

    #[Test]
    public function a_tariff_change_after_the_request_leaves_the_trip_unchanged(): void
    {
        $city = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 0, minimumFare: 1000)->current()->create()->city;
        $this->fakeMapsProvider()->returns(metres: 12_345, seconds: 900);
        $trip = RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest($city, metres: 12_345));
        $pricedWith = $city->current_tariff_id;

        Tariff::factory()->for($city)->fares(baseFare: 900, perKmFare: 400, perMinuteFare: 0, minimumFare: 2000)->current()->create();

        $trip->refresh();
        $this->assertNotSame($pricedWith, $city->refresh()->current_tariff_id);
        $this->assertSame($pricedWith, $trip->tariff_id);
        $this->assertSame('2969', $trip->estimate->getAmount());
    }

    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    public function a_rider_with_an_open_trip_is_refused_without_calling_the_maps_provider_and_no_row_is_written(string $state): void
    {
        $rider = $this->riderWithPaymentMethod();
        $open = Trip::factory()->for($rider, 'rider')->{$state}()->create();
        $maps = $this->fakeMapsProvider();

        $this->assertRefused(
            OpenTripExistsException::class,
            fn () => RequestTrip::make()->handle($rider, $this->tripRequest(City::factory()->create(), 1_000)),
        );

        $maps->assertNotCalled();
        $this->assertModelIs($open, Trip::query()->sole());
    }

    #[Test]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_rider_whose_only_trip_is_closed_requests_again(string $state): void
    {
        $rider = $this->riderWithPaymentMethod();
        Trip::factory()->for($rider, 'rider')->{$state}()->create();

        $trip = RequestTrip::make()->handle($rider, $this->tripRequest(City::factory()->create(), 1_000));

        $this->assertSame(TripStatus::Requested, $trip->status);
        $this->assertSame(2, $rider->trips()->count());
    }

    #[Test]
    #[TestWith(['failed'])]
    #[TestWith(['pending'])]
    public function a_rider_with_an_unpaid_trip_is_refused_without_calling_the_maps_provider_and_no_row_is_written(string $status): void
    {
        $rider = $this->riderWithPaymentMethod();
        $unpaid = Trip::factory()->for($rider, 'rider')->completed()->create();
        LedgerEntry::factory()->for($rider->billingProfile)->create(['trip_id' => $unpaid->id, 'status' => $status]);
        $maps = $this->fakeMapsProvider();

        $this->assertRefused(
            UnpaidTripException::class,
            fn () => RequestTrip::make()->handle($rider, $this->tripRequest(City::factory()->create(), 1_000)),
        );

        $maps->assertNotCalled();
        $this->assertModelIs($unpaid, Trip::query()->sole());
    }

    #[Test]
    public function a_rider_whose_completed_trip_is_paid_requests_again(): void
    {
        $rider = $this->riderWithPaymentMethod();
        $paid = Trip::factory()->for($rider, 'rider')->completed()->create();
        LedgerEntry::factory()->for($rider->billingProfile)->succeeded()->create(['trip_id' => $paid->id]);
        $this->fakeMapsProvider()->returns(1_000, 120);

        $trip = RequestTrip::make()->handle($rider, $this->tripRequest(City::factory()->create(), 1_000));

        $this->assertSame(TripStatus::Requested, $trip->status);
    }

    /**
     * The order of the checks: the open trip, the open trip as a driver, the unpaid trip.
     */
    #[Test]
    public function the_open_trip_as_a_driver_is_checked_before_the_unpaid_trip(): void
    {
        $user = $this->riderWithPaymentMethod();
        LedgerEntry::factory()->for($user->billingProfile)->failed()->create();
        Trip::factory()->matched()->create(['driver_id' => $user->id]);

        $this->assertRefused(
            OpenTripAsDriverException::class,
            fn () => RequestTrip::make()->handle($user, $this->tripRequest(City::factory()->create(), 1_000)),
        );
    }

    /**
     * The rider has no payment method, and their trip is unpaid for that reason: the unpaid trip is checked first.
     */
    #[Test]
    public function the_unpaid_trip_is_checked_before_the_payment_method(): void
    {
        $profile = BillingProfile::factory()->create();
        LedgerEntry::factory()->for($profile)->failed('no_payment_method')->create(['payment_method_id' => null]);

        $this->assertRefused(
            UnpaidTripException::class,
            fn () => RequestTrip::make()->handle($profile->user, $this->tripRequest(City::factory()->create(), 1_000)),
        );
    }

    #[Test]
    public function a_rider_with_no_payment_method_is_refused(): void
    {
        $this->assertRefused(
            PaymentMethodRequiredException::class,
            fn () => RequestTrip::make()->handle(User::factory()->create(), $this->tripRequest(City::factory()->create(), 1_000)),
        );
    }

    /**
     * Open point 17: a user is never in two open trips at once, as a rider or as a driver.
     */
    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    public function the_driver_of_an_open_trip_is_refused_without_calling_the_maps_provider_and_no_row_is_written(string $state): void
    {
        $user = $this->riderWithPaymentMethod();
        $driven = Trip::factory()->{$state}()->create(['driver_id' => $user->id]);
        $maps = $this->fakeMapsProvider();

        $this->assertRefused(
            OpenTripAsDriverException::class,
            fn () => RequestTrip::make()->handle($user, $this->tripRequest(City::factory()->create(), 1_000)),
        );

        $maps->assertNotCalled();
        $this->assertModelIs($driven, Trip::query()->sole());
    }

    #[Test]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_user_whose_driven_trip_ended_requests_a_trip(string $state): void
    {
        $user = $this->riderWithPaymentMethod();
        Trip::factory()->{$state}()->create(['driver_id' => $user->id]);

        $trip = RequestTrip::make()->handle($user, $this->tripRequest(City::factory()->create(), 1_000));

        $this->assertSame(TripStatus::Requested, $trip->status);
        $this->assertSame($user->id, $trip->rider_id);
    }

    #[Test]
    public function another_riders_open_trip_does_not_stop_a_rider(): void
    {
        Trip::factory()->create();

        RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), 1_000));

        $this->assertSame(2, Trip::query()->count());
    }

    #[Test]
    public function when_an_open_trip_of_the_same_rider_appears_after_the_check_the_index_gives_the_same_refusal(): void
    {
        $rider = $this->riderWithPaymentMethod();
        $competitor = Trip::factory()->for($rider, 'rider')->make()->getAttributes();
        $this->insertAfterTheCheck($competitor);

        $this->assertRefused(
            OpenTripExistsException::class,
            fn () => RequestTrip::make()->handle($rider, $this->tripRequest(City::factory()->create(), 1_000)),
        );

        $this->rollBackToTheRaceSavepoint();
        $this->assertSame(1, $rider->trips()->count());
    }

    #[Test]
    public function any_other_insert_failure_is_rethrown(): void
    {
        Trip::creating(fn () => throw new RuntimeException('insert failed'));

        $this->assertRefused(
            RuntimeException::class,
            fn () => RequestTrip::make()->handle($this->riderWithPaymentMethod(), $this->tripRequest(City::factory()->create(), 1_000)),
        );
    }

    /**
     * @param  class-string<Throwable>  $exception
     * @param  callable(): mixed  $request
     */
    private function assertRefused(string $exception, callable $request): void
    {
        $thrown = null;

        try {
            $request();
        } catch (Throwable $caught) {
            $thrown = $caught;
        }

        $this->assertInstanceOf($exception, $thrown);
    }

    /**
     * Makes the check in code miss: when the action inserts its trip, after the check ran,
     * a competing row is inserted first, as a parallel request would.
     *
     * Then it opens a savepoint, because a failed statement aborts the Postgres transaction
     * RefreshDatabase wraps the test in. rollBackToTheRaceSavepoint() rolls back to it after
     * the action, so the competing row stays and the test can query again.
     *
     * @param  array<string, mixed>  $row
     */
    private function insertAfterTheCheck(array $row): void
    {
        $inserted = false;

        Trip::creating(function () use ($row, &$inserted): void {
            if ($inserted) {
                return;
            }

            $inserted = true;
            DB::table('trips')->insert([...$row, 'created_at' => now(), 'updated_at' => now()]);
            DB::beginTransaction();
        });
    }

    private function rollBackToTheRaceSavepoint(): void
    {
        DB::rollBack();
    }

    /**
     * A trip along the meridian from (0, 0) whose straight-line distance is the given whole metres.
     */
    private function tripRequest(City $city, int $metres): TripRequestData
    {
        return TripRequestData::fromArray([
            'city_id' => $city->id,
            'pickup' => ['latitude' => 0.0, 'longitude' => 0.0],
            'dropoff' => ['latitude' => rad2deg($metres / Distance::EarthRadiusMetres), 'longitude' => 0.0],
        ]);
    }
}
