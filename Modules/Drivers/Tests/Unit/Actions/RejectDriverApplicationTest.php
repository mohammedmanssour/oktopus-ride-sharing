<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Drivers\Actions\RejectDriverApplication;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\ApplicationNotPendingException;
use Modules\Drivers\Exceptions\OwnApplicationException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

class RejectDriverApplicationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_rejects_the_application_with_the_reason_and_grants_no_driver_role(): void
    {
        $application = DriverApplication::factory()->create();

        $rejected = RejectDriverApplication::make()->handle($application, User::factory()->create(), 'The licence image is blurred.');

        $this->assertModelIs($application, $rejected);
        $application->refresh();
        $this->assertSame(DriverApplicationStatus::Rejected, $application->status);
        $this->assertSame('The licence image is blurred.', $application->rejection_reason);
        $this->assertFalse($application->user->hasRole(Role::Driver));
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
        $reason = $application->rejection_reason;

        try {
            RejectDriverApplication::make()->handle($application, $admin, 'The licence image is blurred.');
            $this->fail("Expected {$exception}.");
        } catch (Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);
        }

        $application->refresh();
        $this->assertSame($status, $application->status);
        $this->assertSame($reason, $application->rejection_reason);
    }
}
