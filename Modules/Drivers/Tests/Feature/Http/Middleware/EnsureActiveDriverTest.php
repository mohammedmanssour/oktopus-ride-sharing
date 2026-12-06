<?php

namespace Modules\Drivers\Tests\Feature\Http\Middleware;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverLicenceExpiredException;
use Modules\Drivers\Exceptions\NoDriverProfileException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `active-driver` refuses a driver with no driver profile, or with a licence that expired
 * before today (app time zone). Tested on the real "go online" route.
 */
class EnsureActiveDriverTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 23:30:00');
    }

    #[Test]
    public function every_driver_app_route_of_drivers_goes_through_active_driver(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->getActionName(), 'Modules\\Drivers\\')
                && str_starts_with($route->uri(), 'api/driver/'));

        $this->assertNotEmpty($routes);
        $routes->each(fn ($route) => $this->assertContains('active-driver', $route->gatherMiddleware(), $route->uri()));
    }

    #[Test]
    public function a_driver_whose_licence_expires_today_passes(): void
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create(['licence_expires_at' => '2027-03-10']);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.online.store'))
            ->assertOk();
    }

    #[Test]
    public function a_driver_whose_licence_expired_yesterday_is_forbidden_and_an_online_driver_stays_online(): void
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create(['licence_expires_at' => '2027-03-09']);
        $online = DriverStatusChange::factory()->online()->for($driver)->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->deleteJson(route('driver.online.destroy'))
            ->assertForbidden()
            ->assertJsonPath('message', (new DriverLicenceExpiredException)->getMessage());

        $this->assertModelIs($online, DriverStatusChange::query()->sole());
        $this->assertSame(DriverStatus::Online, $driver->currentStatus()->status);
    }

    #[Test]
    public function a_driver_with_no_approved_application_is_forbidden(): void
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->rejected()->create();

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->postJson(route('driver.online.store'))
            ->assertForbidden()
            ->assertJsonPath('message', (new NoDriverProfileException)->getMessage());

        $this->assertSame(0, DriverStatusChange::query()->count());
    }
}
