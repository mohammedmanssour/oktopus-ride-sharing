<?php

namespace Modules\Drivers\Tests\Feature\Http\Controllers\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Audit\Models\AuditEntry;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\ApplicationNotPendingException;
use Modules\Drivers\Exceptions\LicenceExpiredException;
use Modules\Drivers\Exceptions\OwnApplicationException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Notifications\DriverApplicationDecidedNotification;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use Modules\Users\Tests\Support\StartsNextRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class DriverApplicationApprovalsControllerTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;
    use StartsNextRequest;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(DriverApplication::LicenceImageDisk);
        Carbon::setTestNow('2027-03-10 10:00:00');
        Notification::fake();
    }

    #[Test]
    public function an_approval_sends_the_applicant_one_approval_email(): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertOk();

        Notification::assertSentToTimes($application->user, DriverApplicationDecidedNotification::class, 1);
        Notification::assertSentTo(
            $application->user,
            fn (DriverApplicationDecidedNotification $notification): bool => $notification->application->is($application)
                && $notification->application->status === DriverApplicationStatus::Approved,
        );
        Notification::assertCount(1);
    }

    #[Test]
    public function an_admin_approves_a_pending_application_and_the_applicant_becomes_a_driver(): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertOk()
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.applicant.id', $application->user_id)
            ->assertJsonMissingPath('data.licence_image');

        $this->assertSame(DriverApplicationStatus::Approved, $application->refresh()->status);
        $this->assertTrue($application->user->hasRole(Role::Driver));
    }

    #[Test]
    public function the_approved_applicant_logs_in_to_the_driver_app(): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertOk();

        $this->startNextRequest();

        $this->postJson(route('driver.login.attempt'), [
            'email' => $application->user->email,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('data.id', $application->user_id);
    }

    #[Test]
    public function an_approval_leaves_one_audit_entry_with_the_admin_the_application_and_the_status_before_and_after(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertOk();

        $entry = AuditEntry::query()->sole();
        $this->assertSame($admin->id, $entry->admin_id);
        $this->assertSame('driver_application.approved', $entry->action);
        $this->assertSame($application->getMorphClass(), $entry->record_type);
        $this->assertSame($application->id, $entry->record_id);
        $this->assertSame(['status' => 'pending', 'rejection_reason' => null], $entry->original);
        $this->assertSame(['status' => 'approved', 'rejection_reason' => null], $entry->changes);
    }

    #[Test]
    #[TestWith(['approved'])]
    #[TestWith(['rejected'])]
    public function approving_a_decided_application_is_a_conflict_and_leaves_no_audit_entry_and_sends_no_email(string $state): void
    {
        $application = DriverApplication::factory()->{$state}()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertConflict()
            ->assertJsonPath('message', (new ApplicationNotPendingException)->getMessage());

        $this->assertSame($state, $application->refresh()->status->value);
        $this->assertSame(0, AuditEntry::query()->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function a_second_approval_after_the_first_committed_is_a_conflict_and_leaves_one_audit_entry_and_one_email(): void
    {
        $application = DriverApplication::factory()->create();
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        $this->withToken($token)->postJson(route('admin.driver-applications.approvals.store', $application))->assertOk();

        $this->withToken($token)
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertConflict();

        $this->assertSame(1, AuditEntry::query()->count());
        Notification::assertSentToTimes($application->user, DriverApplicationDecidedNotification::class, 1);
    }

    #[Test]
    public function approving_a_licence_that_expired_yesterday_is_a_conflict_and_changes_nothing_and_sends_no_email(): void
    {
        $application = DriverApplication::factory()->create(['licence_expires_at' => '2027-03-09']);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertConflict()
            ->assertJsonPath('message', (new LicenceExpiredException)->getMessage());

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
        $this->assertFalse($application->user->hasRole(Role::Driver));
        $this->assertSame(0, AuditEntry::query()->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function approving_a_licence_that_expires_today_is_accepted(): void
    {
        $application = DriverApplication::factory()->create(['licence_expires_at' => '2027-03-10']);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertOk();

        $this->assertSame(DriverApplicationStatus::Approved, $application->refresh()->status);
    }

    #[Test]
    public function an_admin_approving_their_own_application_is_forbidden_and_changes_nothing_and_sends_no_email(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $application = DriverApplication::factory()->for($admin)->create();

        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertForbidden()
            ->assertJsonPath('message', (new OwnApplicationException)->getMessage());

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
        $this->assertFalse($admin->hasRole(Role::Driver));
        $this->assertSame(0, AuditEntry::query()->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function a_failed_role_grant_leaves_the_application_pending_and_no_audit_entry_and_sends_no_email(): void
    {
        $application = DriverApplication::factory()->create();
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        GrantRole::shouldRun()->andThrow(new RuntimeException('The role grant failed.'));

        $this->withToken($token)
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertServerError();

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
        $this->assertSame(0, AuditEntry::query()->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function a_failed_status_save_leaves_the_applicant_without_the_driver_role_and_no_audit_entry(): void
    {
        $application = DriverApplication::factory()->create();
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        DriverApplication::saving(fn () => throw new RuntimeException('The status save failed.'));
        $this->beforeApplicationDestroyed(fn () => DriverApplication::flushEventListeners());

        $this->withToken($token)
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertServerError();

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
        $this->assertFalse($application->user->hasRole(Role::Driver));
        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function an_unknown_application_is_not_found(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', 999999))
            ->assertNotFound();
    }

    #[Test]
    public function a_rider_on_the_admin_panel_is_forbidden(): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.approvals.store', $application))
            ->assertForbidden();

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
    }

    #[Test]
    public function a_request_without_a_credential_is_unauthenticated(): void
    {
        $this->postJson(route('admin.driver-applications.approvals.store', DriverApplication::factory()->create()))
            ->assertUnauthorized();
    }
}
