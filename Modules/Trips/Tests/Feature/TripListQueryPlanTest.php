<?php

namespace Modules\Trips\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Cities\Models\City;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The query plans of the trip lists, with 100,000 trips in the table: 1,000 for each of 100 riders, or of
 * 100 drivers. Each test
 * asks Postgres to explain the queries that the route ran on the trips table.
 */
class TripListQueryPlanTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase;

    #[Test]
    #[TestWith([[]], 'no filter')]
    #[TestWith([['status' => 'completed']], 'a status')]
    #[TestWith([['page' => 30]], 'a late page')]
    public function the_riders_trip_list_scans_no_full_table(array $query): void
    {
        $riders = User::factory()->count(100)->create();
        $this->insertTrips($riders->modelKeys(), $riders->modelKeys());
        $token = $this->tokenFor($riders->first(), Channel::UserApp);

        $plans = $this->plansOfTripQueries(fn () => $this->withToken($token)->getJson(route('trips.index', $query))->assertOk()->assertJsonCount(20, 'data'));

        $this->assertNotEmpty($plans);
        foreach ($plans as $plan) {
            $this->assertStringNotContainsString('Seq Scan on trips', $plan);
        }
    }

    #[Test]
    #[TestWith([[]], 'no filter')]
    #[TestWith([['status' => 'completed']], 'a status')]
    #[TestWith([['page' => 30]], 'a late page')]
    public function the_drivers_trip_list_scans_no_full_table(array $query): void
    {
        $users = User::factory()->count(99)->create();
        $driver = $this->userWithRole(Role::Driver);
        $this->insertTrips($users->modelKeys(), [$driver->id, ...$users->modelKeys()]);
        $token = $this->tokenFor($driver, Channel::DriverApp);

        $plans = $this->plansOfTripQueries(fn () => $this->withToken($token)->getJson(route('driver.trips.index', $query))->assertOk()->assertJsonCount(20, 'data'));

        $this->assertNotEmpty($plans);
        foreach ($plans as $plan) {
            $this->assertStringNotContainsString('Seq Scan on trips', $plan);
        }
    }

    /**
     * Writes 100,000 ended trips with one statement, half completed and half cancelled, and refreshes the
     * statistics the planner reads.
     *
     * @param  list<int>  $riderIds
     * @param  list<int>  $driverIds
     */
    private function insertTrips(array $riderIds, array $driverIds): void
    {
        $city = City::factory()->create();

        DB::statement(
            "insert into trips (rider_id, driver_id, city_id, tariff_id, pickup_latitude, pickup_longitude, dropoff_latitude, dropoff_longitude, distance_metres, currency, estimate, status, created_at, updated_at)
            select (?::int[])[1 + (number % ?)], (?::int[])[1 + (number % ?)], ?, ?, 25.2048, 55.2708, 25.1972, 55.2744, 917, 'AED', 2000, case when number % 2 = 0 then 'completed' else 'cancelled' end, now(), now()
            from generate_series(1, 100000) as number",
            ['{'.implode(',', $riderIds).'}', count($riderIds), '{'.implode(',', $driverIds).'}', count($driverIds), $city->id, $city->current_tariff_id],
        );
        DB::statement('analyze trips');
    }

    /**
     * @return list<string> the plan of each query on the trips table that the callback ran
     */
    private function plansOfTripQueries(callable $callback): array
    {
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (str_contains($query->sql, 'from "trips"')) {
                $queries[] = $query;
            }
        });

        $callback();

        return array_map(
            fn (QueryExecuted $query): string => implode("\n", array_column(DB::select('explain '.$query->sql, $query->bindings), 'QUERY PLAN')),
            $queries,
        );
    }
}
