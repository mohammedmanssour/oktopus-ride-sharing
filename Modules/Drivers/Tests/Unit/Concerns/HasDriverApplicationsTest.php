<?php

namespace Modules\Drivers\Tests\Unit\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HasDriverApplicationsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_driver_profile_is_the_users_approved_application(): void
    {
        $user = User::factory()->create();
        DriverApplication::factory()->for($user)->rejected()->create();
        $approved = DriverApplication::factory()->for($user)->approved()->create();

        $this->assertModelIs($approved, $user->driverProfile);
    }

    #[Test]
    public function a_user_without_an_approved_application_has_no_driver_profile(): void
    {
        $user = User::factory()->create();
        DriverApplication::factory()->for($user)->create();
        DriverApplication::factory()->for($user)->rejected()->create();

        $this->assertNull($user->driverProfile);
    }
}
