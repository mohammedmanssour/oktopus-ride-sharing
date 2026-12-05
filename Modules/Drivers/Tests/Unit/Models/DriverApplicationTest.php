<?php

namespace Modules\Drivers\Tests\Unit\Models;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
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
}
