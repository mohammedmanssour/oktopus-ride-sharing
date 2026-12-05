<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Actions\ApproveDriverApplication;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\ApplicationNotPendingException;
use Modules\Drivers\Exceptions\LicenceExpiredException;
use Modules\Drivers\Exceptions\OwnApplicationException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

class ApproveDriverApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function it_approves_the_application_and_grants_the_applicant_the_driver_role(): void
    {
        $application = DriverApplication::factory()->create();

        $approved = ApproveDriverApplication::make()->handle($application, User::factory()->create());

        $this->assertModelIs($application, $approved);
        $this->assertSame(DriverApplicationStatus::Approved, $application->refresh()->status);
        $this->assertTrue($application->user->hasRole(Role::Driver));
        $this->assertModelIs($application, $application->user->driverProfile);
    }

    #[Test]
    public function it_accepts_a_licence_that_expires_today(): void
    {
        $application = DriverApplication::factory()->create(['licence_expires_at' => '2027-03-10']);

        ApproveDriverApplication::make()->handle($application, User::factory()->create());

        $this->assertSame(DriverApplicationStatus::Approved, $application->refresh()->status);
    }

    #[Test]
    #[TestWith(['approved'])]
    #[TestWith(['rejected'])]
    public function it_refuses_a_decided_application(string $state): void
    {
        $application = DriverApplication::factory()->{$state}()->create();

        $this->assertRefused(ApplicationNotPendingException::class, $application, User::factory()->create());
    }

    #[Test]
    public function it_refuses_a_licence_that_expired_before_today(): void
    {
        $application = DriverApplication::factory()->create(['licence_expires_at' => '2027-03-09']);

        $this->assertRefused(LicenceExpiredException::class, $application, User::factory()->create());
    }

    #[Test]
    public function it_refuses_the_admin_who_is_the_applicant(): void
    {
        $application = DriverApplication::factory()->create();

        $this->assertRefused(OwnApplicationException::class, $application, $application->user);
    }

    /**
     * @param  class-string<Throwable>  $exception
     */
    private function assertRefused(string $exception, DriverApplication $application, User $admin): void
    {
        $status = $application->status;

        try {
            ApproveDriverApplication::make()->handle($application, $admin);
            $this->fail("Expected {$exception}.");
        } catch (Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);
        }

        $this->assertSame($status, $application->refresh()->status);
        $this->assertFalse($application->user->hasRole(Role::Driver));
    }
}
