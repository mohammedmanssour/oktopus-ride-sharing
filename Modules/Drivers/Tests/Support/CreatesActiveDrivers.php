<?php

namespace Modules\Drivers\Tests\Support;

use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;

/**
 * Builds a driver who passes the `active-driver` middleware. Use it with CreatesUsersWithRoles.
 */
trait CreatesActiveDrivers
{
    abstract protected function userWithRole(Role $role): User;

    /**
     * A user with the driver role and a driver profile valid today.
     */
    protected function driver(): User
    {
        $driver = $this->userWithRole(Role::Driver);
        DriverApplication::factory()->for($driver)->approved()->create();

        return $driver;
    }
}
