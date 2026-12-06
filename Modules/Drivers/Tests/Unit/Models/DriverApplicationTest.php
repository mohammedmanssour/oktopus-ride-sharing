<?php

namespace Modules\Drivers\Tests\Unit\Models;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\ApplicationNotPendingException;
use Modules\Drivers\Exceptions\OwnApplicationException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DriverApplicationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_second_approved_application_for_one_user_is_refused_by_the_approved_user_index(): void
    {
        $user = User::factory()->create();
        DriverApplication::factory()->for($user)->approved()->create();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage(DriverApplication::ApprovedUserIndex);

        DriverApplication::factory()->for($user)->approved()->create();
    }

    #[Test]
    public function the_audit_values_hold_only_the_status_and_the_rejection_reason(): void
    {
        $application = DriverApplication::factory()->rejected()->create(['rejection_reason' => 'The image is blurred.']);

        $this->assertSame(['status' => 'rejected', 'rejection_reason' => 'The image is blurred.'], $application->toAuditableArray());
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function another_user_may_decide_a_pending_application(): void
    {
        DriverApplication::factory()->create()->ensureDecidableBy(User::factory()->create());
    }

    #[Test]
    #[TestWith(['approved'])]
    #[TestWith(['rejected'])]
    public function a_decided_application_may_not_be_decided_again(string $state): void
    {
        $application = DriverApplication::factory()->{$state}()->create();

        $this->expectException(ApplicationNotPendingException::class);

        $application->ensureDecidableBy(User::factory()->create());
    }

    #[Test]
    public function the_applicant_may_not_decide_their_own_application(): void
    {
        $application = DriverApplication::factory()->create();

        $this->expectException(OwnApplicationException::class);

        $application->ensureDecidableBy($application->user);
    }

    #[Test]
    public function approving_saves_the_approved_status(): void
    {
        $application = DriverApplication::factory()->create();

        $application->approve();

        $this->assertSame(DriverApplicationStatus::Approved, $application->fresh()->status);
    }

    #[Test]
    public function rejecting_saves_the_rejected_status_and_the_reason(): void
    {
        $application = DriverApplication::factory()->create();

        $application->reject('The image is blurred.');

        $application->refresh();
        $this->assertSame(DriverApplicationStatus::Rejected, $application->status);
        $this->assertSame('The image is blurred.', $application->rejection_reason);
    }

    #[Test]
    #[TestWith(['2027-03-09', true])]
    #[TestWith(['2027-03-10', false])]
    #[TestWith(['2027-03-11', false])]
    public function the_licence_is_expired_only_when_it_ended_before_today(string $expiresAt, bool $expired): void
    {
        Carbon::setTestNow('2027-03-10 23:59:00');
        $application = DriverApplication::factory()->make(['licence_expires_at' => $expiresAt]);

        $this->assertSame($expired, $application->isLicenceExpired());
    }
}
