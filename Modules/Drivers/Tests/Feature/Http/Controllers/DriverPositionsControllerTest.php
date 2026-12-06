<?php

namespace Modules\Drivers\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Exceptions\DriverLicenceExpiredException;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Exceptions\NoDriverProfileException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Models\DriverPosition;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DriverPositionsControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function an_online_driver_sends_a_position_and_it_is_recorded_at_the_server_time(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->online()->for($driver)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->putJson(route('driver.position.update'), ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertOk()
            ->assertExactJson(['data' => [
                'latitude' => 25.2048,
                'longitude' => 55.2708,
                'created_at' => '2027-03-10T10:00:00.000000Z',
                'is_stale' => false,
            ]]);

        $position = DriverPosition::query()->sole();
        $this->assertSame($driver->id, $position->user_id);
        $this->assertSame(25.2048, $position->latitude);
        $this->assertSame(55.2708, $position->longitude);
        $this->assertSame('2027-03-10 10:00:00', $position->created_at->toDateTimeString());
    }

    #[Test]
    public function a_busy_driver_sends_a_position(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->busy()->for($driver)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->putJson(route('driver.position.update'), ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertOk();

        $this->assertSame($driver->id, DriverPosition::query()->sole()->user_id);
    }

    #[Test]
    public function an_offline_driver_gets_a_conflict_and_no_position_is_stored(): void
    {
        $driver = $this->driver();
        $online = DriverStatusChange::factory()->online()->for($driver)->create();
        DriverStatusChange::factory()->offline()->after($online)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->putJson(route('driver.position.update'), ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertConflict()
            ->assertJsonPath('message', (new DriverOfflineException)->getMessage());

        $this->assertSame(0, DriverPosition::query()->count());
    }

    #[Test]
    public function a_driver_with_no_status_history_is_offline_and_gets_a_conflict(): void
    {
        $driver = $this->driver();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->putJson(route('driver.position.update'), ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertConflict();

        $this->assertSame(0, DriverPosition::query()->count());
    }

    #[Test]
    public function each_position_adds_a_row_and_the_newest_is_the_drivers_position(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->online()->for($driver)->create();
        $token = $this->tokenFor($driver, Channel::DriverApp);

        $this->withToken($token)
            ->putJson(route('driver.position.update'), ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertOk();

        Carbon::setTestNow('2027-03-10 10:00:05');

        $this->withToken($token)
            ->putJson(route('driver.position.update'), ['latitude' => -33.8688, 'longitude' => 151.2093])
            ->assertOk();

        $this->assertSame(2, $driver->driverPositions()->count());

        $this->withToken($token)
            ->getJson(route('driver.position.show'))
            ->assertOk()
            ->assertExactJson(['data' => [
                'latitude' => -33.8688,
                'longitude' => 151.2093,
                'created_at' => '2027-03-10T10:00:05.000000Z',
                'is_stale' => false,
            ]]);
    }

    #[Test]
    public function a_thousand_position_updates_from_one_driver_leave_a_thousand_rows_and_the_newest_is_read(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->online()->for($driver)->create();
        $token = $this->tokenFor($driver, Channel::DriverApp);

        for ($update = 1; $update <= 1000; $update++) {
            $this->withToken($token)
                ->putJson(route('driver.position.update'), ['latitude' => 25 + $update / 10000, 'longitude' => 55.2708])
                ->assertOk();
        }

        $this->assertSame(1000, $driver->driverPositions()->count());

        $this->withToken($token)
            ->getJson(route('driver.position.show'))
            ->assertOk()
            ->assertJsonPath('data.latitude', 25.1);
    }

    #[Test]
    public function a_position_with_a_missing_field_is_unprocessable_and_not_stored(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->online()->for($driver)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->putJson(route('driver.position.update'), ['latitude' => 91])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);

        $this->assertSame(0, DriverPosition::query()->count());
    }

    #[Test]
    public function a_driver_views_their_position(): void
    {
        $driver = $this->driver();
        DriverPosition::factory()->for($driver)->create([
            'latitude' => 25.2048,
            'longitude' => 55.2708,
            'created_at' => '2027-03-10 09:59:50',
        ]);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.position.show'))
            ->assertOk()
            ->assertExactJson(['data' => [
                'latitude' => 25.2048,
                'longitude' => 55.2708,
                'created_at' => '2027-03-10T09:59:50.000000Z',
                'is_stale' => false,
            ]]);
    }

    #[Test]
    public function a_position_is_fresh_at_30_seconds_and_stale_at_31_seconds(): void
    {
        $driver = $this->driver();
        DriverPosition::factory()->for($driver)->create(['created_at' => '2027-03-10 10:00:00']);
        $token = $this->tokenFor($driver, Channel::DriverApp);

        $this->travelTo('2027-03-10 10:00:30');
        $this->withToken($token)
            ->getJson(route('driver.position.show'))
            ->assertJsonPath('data.is_stale', false);

        $this->travelTo('2027-03-10 10:00:31');
        $this->withToken($token)
            ->getJson(route('driver.position.show'))
            ->assertJsonPath('data.is_stale', true);
    }

    #[Test]
    public function a_driver_with_no_position_gets_null_data(): void
    {
        $driver = $this->driver();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(route('driver.position.show'))
            ->assertOk()
            ->assertExactJson(['data' => null]);
    }

    #[Test]
    public function going_offline_keeps_the_position_history(): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->online()->for($driver)->create();
        DriverPosition::factory()->for($driver)->count(2)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->deleteJson(route('driver.online.destroy'))
            ->assertOk();

        $this->assertSame(2, $driver->driverPositions()->count());
    }

    #[Test]
    #[TestWith(['getJson', 'driver.position.show'])]
    #[TestWith(['putJson', 'driver.position.update'])]
    public function a_driver_whose_licence_expired_is_forbidden(string $method, string $route): void
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create(['licence_expires_at' => '2027-03-09']);
        DriverStatusChange::factory()->online()->for($driver)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->{$method}(route($route), ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertForbidden()
            ->assertJsonPath('message', (new DriverLicenceExpiredException)->getMessage());

        $this->assertSame(0, DriverPosition::query()->count());
    }

    #[Test]
    #[TestWith(['getJson', 'driver.position.show'])]
    #[TestWith(['putJson', 'driver.position.update'])]
    public function a_driver_with_no_driver_profile_is_forbidden(string $method, string $route): void
    {
        $driver = $this->userWithRole(Role::Driver);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->{$method}(route($route), ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertForbidden()
            ->assertJsonPath('message', (new NoDriverProfileException)->getMessage());
    }

    #[Test]
    #[TestWith(['getJson', 'driver.position.show'])]
    #[TestWith(['putJson', 'driver.position.update'])]
    public function a_rider_is_forbidden(string $method, string $route): void
    {
        $rider = $this->userWithRole(Role::Rider);

        $this->withToken($this->tokenFor($rider, Channel::DriverApp))
            ->{$method}(route($route), ['latitude' => 25.2048, 'longitude' => 55.2708])
            ->assertForbidden();

        $this->assertSame(0, DriverPosition::query()->count());
    }

    #[Test]
    #[TestWith(['getJson', 'driver.position.show'])]
    #[TestWith(['putJson', 'driver.position.update'])]
    public function a_guest_is_unauthenticated(string $method, string $route): void
    {
        $this->{$method}(route($route), ['latitude' => 25.2048, 'longitude' => 55.2708])->assertUnauthorized();
    }

    /**
     * A user with the driver role and a driver profile valid today.
     */
    private function driver(): User
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create();

        return $driver;
    }
}
