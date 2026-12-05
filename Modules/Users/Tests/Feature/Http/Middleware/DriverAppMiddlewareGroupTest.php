<?php

namespace Modules\Users\Tests\Feature\Http\Middleware;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The `driver-app` group admits a credential issued for the driver app, held by a user
 * who has the driver role now (ADR 0001). No real route uses it before step 09, so the
 * test guards a route of its own.
 */
class DriverAppMiddlewareGroupTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;

    private const string GUARDED_URI = '/api/_test/driver-app-only';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', Channel::DriverApp->value])
            ->get(self::GUARDED_URI, fn () => response()->noContent());
    }

    #[Test]
    public function a_drivers_driver_app_token_passes(): void
    {
        $driver = $this->userWithRole(Role::Driver);

        $this->withToken($this->tokenFor($driver, Channel::DriverApp))
            ->getJson(self::GUARDED_URI)
            ->assertNoContent();
    }

    #[Test]
    #[TestWith([Channel::UserApp])]
    #[TestWith([Channel::AdminPanel])]
    public function a_drivers_token_from_another_channel_is_forbidden(Channel $channel): void
    {
        $driver = $this->userWithRole(Role::Driver);

        $this->withToken($this->tokenFor($driver, $channel))
            ->getJson(self::GUARDED_URI)
            ->assertForbidden();
    }

    #[Test]
    public function a_driver_app_token_whose_user_lost_the_driver_role_is_forbidden(): void
    {
        $driver = $this->userWithRole(Role::Driver);
        $token = $this->tokenFor($driver, Channel::DriverApp);

        $driver->removeRole(Role::Driver->value);

        $this->withToken($token)
            ->getJson(self::GUARDED_URI)
            ->assertForbidden();
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $this->getJson(self::GUARDED_URI)->assertUnauthorized();
    }
}
