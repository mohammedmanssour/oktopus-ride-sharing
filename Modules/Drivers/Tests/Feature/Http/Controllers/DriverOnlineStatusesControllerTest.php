<?php

namespace Modules\Drivers\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DriverOnlineStatusesControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function an_offline_driver_goes_online_and_gets_the_status_and_since(): void
    {
        $driver = $this->driver();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.online.store'))
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'online', 'since' => '2027-03-10T10:00:00.000000Z']]);

        $row = $driver->driverStatusChanges()->sole();
        $this->assertSame(DriverStatus::Online, $row->status);
        $this->assertNull($row->previous_id);
    }

    #[Test]
    public function an_online_driver_goes_offline_with_a_row_that_replaces_the_online_row(): void
    {
        $driver = $this->driver();
        $online = DriverStatusChange::factory()->online()->for($driver)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->deleteJson(route('driver.online.destroy'))
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'offline', 'since' => '2027-03-10T10:00:00.000000Z']]);

        $row = $driver->driverStatusChanges()->where('previous_id', $online->id)->sole();
        $this->assertSame(DriverStatus::Offline, $row->status);
    }

    #[Test]
    public function a_driver_with_no_history_going_offline_is_offline_with_a_null_since(): void
    {
        $driver = $this->driver();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->deleteJson(route('driver.online.destroy'))
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'offline', 'since' => null]]);

        $this->assertSame(0, DriverStatusChange::query()->count());
    }

    #[Test]
    public function an_online_driver_going_online_again_adds_no_row_and_gets_the_current_status(): void
    {
        $driver = $this->driver();
        Carbon::setTestNow('2027-03-10 09:00:00');
        DriverStatusChange::factory()->online()->for($driver)->create();
        Carbon::setTestNow('2027-03-10 10:00:00');

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.online.store'))
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'online', 'since' => '2027-03-10T09:00:00.000000Z']]);

        $this->assertSame(1, DriverStatusChange::query()->count());
    }

    #[Test]
    #[TestWith(['postJson', 'driver.online.store'])]
    #[TestWith(['deleteJson', 'driver.online.destroy'])]
    public function a_busy_driver_gets_a_conflict_and_no_row_is_added(string $method, string $route): void
    {
        $driver = $this->driver();
        DriverStatusChange::factory()->busy()->for($driver)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->{$method}(route($route))
            ->assertConflict()
            ->assertJsonPath('message', (new DriverBusyException)->getMessage());

        $this->assertSame(1, DriverStatusChange::query()->count());
    }

    #[Test]
    #[TestWith(['postJson', 'driver.online.store'])]
    #[TestWith(['deleteJson', 'driver.online.destroy'])]
    public function a_rider_is_forbidden(string $method, string $route): void
    {
        $rider = $this->userWithRole(Role::Rider);

        $this->withToken($this->tokenFor($rider, Channel::DriverApp))
            ->{$method}(route($route))
            ->assertForbidden();

        $this->assertSame(0, DriverStatusChange::query()->count());
    }

    #[Test]
    #[TestWith(['postJson', 'driver.online.store'])]
    #[TestWith(['deleteJson', 'driver.online.destroy'])]
    public function a_guest_is_unauthenticated(string $method, string $route): void
    {
        $this->{$method}(route($route))->assertUnauthorized();
    }

    #[Test]
    #[TestWith(['postJson', 'driver.online.store'])]
    #[TestWith(['deleteJson', 'driver.online.destroy'])]
    public function a_drivers_user_app_token_is_forbidden(string $method, string $route): void
    {
        $driver = $this->driver();

        $this->withToken($this->tokenFor($driver, Channel::UserApp))
            ->{$method}(route($route))
            ->assertForbidden();

        $this->assertSame(0, DriverStatusChange::query()->count());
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
