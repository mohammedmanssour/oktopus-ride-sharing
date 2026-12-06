<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Drivers\Models\DriverPosition;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Shared\Support\Distance;
use Modules\Shared\Support\Point;
use Modules\Trips\Actions\FindNearbyDrivers;
use Modules\Trips\Data\NearbyDriverData;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Support\CreatesNearbyDrivers;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FindNearbyDriversTest extends TestCase
{
    use CreatesNearbyDrivers,
        RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $this->trip = Trip::factory()->requested()->create();
    }

    #[Test]
    public function an_online_driver_with_a_valid_licence_and_a_fresh_position_within_the_radius_is_nearby_with_their_distance(): void
    {
        $driver = $this->nearbyDriver(metres: 1_000);

        $nearby = FindNearbyDrivers::make()->handle($this->trip);

        $this->assertCount(1, $nearby);
        $this->assertInstanceOf(NearbyDriverData::class, $nearby->sole());
        $this->assertModelIs($driver, $nearby->sole()->driver);
        $this->assertSame(1_000, $nearby->sole()->distance_metres);
    }

    #[Test]
    public function a_driver_at_1999_metres_is_nearby_and_a_driver_at_2001_metres_is_not(): void
    {
        $inside = $this->nearbyDriver(metres: 1_999);
        $this->nearbyDriver(metres: 2_001);

        $this->assertNearbyDrivers([$inside]);
    }

    #[Test]
    public function the_radius_comes_from_configuration(): void
    {
        config(['trips.matching.radius_metres' => 500]);
        $inside = $this->nearbyDriver(metres: 499);
        $this->nearbyDriver(metres: 501);

        $this->assertNearbyDrivers([$inside]);
    }

    /**
     * The expected distance comes from the PHP haversine, which has tests of its own.
     */
    #[Test]
    public function a_driver_east_of_the_pickup_within_the_radius_is_nearby(): void
    {
        $east = ['latitude' => 25.2048, 'longitude' => 55.2858];
        $this->activeOnlineDriverAt($east);

        $nearby = FindNearbyDrivers::make()->handle($this->trip);

        $metres = Distance::straightLineMetres($this->trip->pickup, Point::fromArray($east));
        $this->assertGreaterThan(1_400, $metres);
        $this->assertSame($metres, $nearby->sole()->distance_metres);
    }

    #[Test]
    #[TestWith([30, true])]
    #[TestWith([31, false])]
    public function a_position_30_seconds_old_counts_and_31_seconds_old_does_not(int $seconds, bool $isNearby): void
    {
        $driver = $this->nearbyDriver(metres: 1_000, positionAgeSeconds: $seconds);

        $this->assertNearbyDrivers($isNearby ? [$driver] : []);
    }

    #[Test]
    public function a_driver_who_never_sent_a_position_is_not_nearby(): void
    {
        $driver = $this->nearbyDriver(metres: 1_000);
        $driver->driverPositions()->delete();

        $this->assertNearbyDrivers([]);
    }

    #[Test]
    public function an_offline_driver_is_not_nearby(): void
    {
        $driver = $this->nearbyDriver(metres: 1_000);
        DriverStatusChange::factory()->offline()->after($driver->currentDriverStatus)->create();

        $this->assertNearbyDrivers([]);
    }

    #[Test]
    public function a_driver_who_never_went_online_is_not_nearby(): void
    {
        $driver = $this->nearbyDriver(metres: 1_000);
        $driver->driverStatusChanges()->delete();

        $this->assertNearbyDrivers([]);
    }

    #[Test]
    public function a_busy_driver_is_not_nearby(): void
    {
        $driver = $this->nearbyDriver(metres: 1_000);
        DriverStatusChange::factory()->busy()->after($driver->currentDriverStatus)->create();

        $this->assertNearbyDrivers([]);
    }

    #[Test]
    public function a_driver_whose_licence_expired_yesterday_is_not_nearby_and_one_that_expires_today_is(): void
    {
        $expired = $this->nearbyDriver(metres: 1_000);
        $expired->driverProfile->update(['licence_expires_at' => '2027-03-09']);
        $today = $this->nearbyDriver(metres: 1_000);
        $today->driverProfile->update(['licence_expires_at' => '2027-03-10']);

        $this->assertNearbyDrivers([$today]);
    }

    #[Test]
    public function a_driver_with_no_approved_driver_profile_is_not_nearby(): void
    {
        $driver = $this->nearbyDriver(metres: 1_000);
        $driver->driverProfile->update(['status' => 'rejected']);

        $this->assertNearbyDrivers([]);
    }

    #[Test]
    public function the_rider_of_the_trip_is_not_nearby(): void
    {
        $rider = $this->nearbyDriver(metres: 1_000);
        $this->trip->update(['rider_id' => $rider->id]);

        $this->assertNearbyDrivers([]);
    }

    #[Test]
    #[TestWith(['requested', false])]
    #[TestWith(['matched', false])]
    #[TestWith(['enRoute', false])]
    #[TestWith(['inProgress', false])]
    #[TestWith(['completed', true])]
    #[TestWith(['cancelled', true])]
    public function a_driver_with_an_open_trip_as_a_rider_is_not_nearby(string $state, bool $isNearby): void
    {
        $driver = $this->nearbyDriver(metres: 1_000);
        Trip::factory()->for($driver, 'rider')->{$state}()->create();

        $this->assertNearbyDrivers($isNearby ? [$driver] : []);
    }

    #[Test]
    public function only_the_newest_position_counts(): void
    {
        $movedAway = $this->nearbyDriver(metres: 1_000);
        DriverPosition::factory()->for($movedAway, 'user')->create($this->pointNorthOfPickup(5_000));
        $movedIn = $this->nearbyDriver(metres: 5_000);
        DriverPosition::factory()->for($movedIn, 'user')->create($this->pointNorthOfPickup(1_500));

        $nearby = FindNearbyDrivers::make()->handle($this->trip);

        $this->assertModelIs($movedIn, $nearby->sole()->driver);
        $this->assertSame(1_500, $nearby->sole()->distance_metres);
    }

    #[Test]
    public function only_the_newest_status_counts(): void
    {
        $wentOffline = $this->nearbyDriver(metres: 1_000);
        DriverStatusChange::factory()->offline()->after($wentOffline->currentDriverStatus)->create();
        $backOnline = $this->nearbyDriver(metres: 1_000);
        $offline = DriverStatusChange::factory()->offline()->after($backOnline->currentDriverStatus)->create();
        DriverStatusChange::factory()->online()->after($offline)->create();

        $this->assertNearbyDrivers([$backOnline]);
    }

    #[Test]
    public function every_nearby_driver_is_found_with_one_query(): void
    {
        $drivers = [$this->nearbyDriver(metres: 500), $this->nearbyDriver(metres: 1_000), $this->nearbyDriver(metres: 1_500)];
        $this->nearbyDriver(metres: 3_000);

        DB::enableQueryLog();
        $nearby = FindNearbyDrivers::make()->handle($this->trip);
        $queries = DB::getQueryLog();

        $this->assertCount(1, $queries);
        $this->assertStringContainsString('asin(', $queries[0]['query'], 'The distance filter runs in SQL, not in PHP over all drivers.');
        $this->assertEqualsCanonicalizing(
            array_map(fn (User $driver): int => $driver->id, $drivers),
            $nearby->map(fn (NearbyDriverData $found): int => $found->driver->id)->all(),
        );
    }

    private function nearbyDriver(int $metres, int $positionAgeSeconds = 0): User
    {
        return $this->driverNorthOf($this->trip->pickup, $metres, $positionAgeSeconds);
    }

    /**
     * @return array{latitude: float, longitude: float}
     */
    private function pointNorthOfPickup(int $metres): array
    {
        return $this->pointNorthOf($this->trip->pickup, $metres);
    }

    /**
     * @param  list<User>  $expected
     */
    private function assertNearbyDrivers(array $expected): void
    {
        $this->assertEqualsCanonicalizing(
            array_map(fn (User $driver): int => $driver->id, $expected),
            FindNearbyDrivers::make()->handle($this->trip)->map(fn (NearbyDriverData $found): int => $found->driver->id)->all(),
        );
    }
}
