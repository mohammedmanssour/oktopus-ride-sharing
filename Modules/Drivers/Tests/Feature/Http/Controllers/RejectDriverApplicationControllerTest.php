<?php

namespace Modules\Drivers\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Audit\Models\AuditEntry;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\ApplicationNotPendingException;
use Modules\Drivers\Exceptions\OwnApplicationException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Notifications\DriverApplicationDecidedNotification;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class RejectDriverApplicationControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string Reason = 'The licence image is blurred.';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(DriverApplication::LicenceImageDisk);
        Carbon::setTestNow('2027-03-10 10:00:00');
        Notification::fake();
    }

    #[Test]
    public function a_rejection_sends_the_applicant_one_rejection_email_with_the_reason(): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => self::Reason])
            ->assertOk();

        Notification::assertSentToTimes($application->user, DriverApplicationDecidedNotification::class, 1);
        Notification::assertSentTo(
            $application->user,
            fn (DriverApplicationDecidedNotification $notification): bool => $notification->application->is($application)
                && $notification->application->status === DriverApplicationStatus::Rejected
                && $notification->application->rejection_reason === self::Reason,
        );
        Notification::assertCount(1);
    }

    #[Test]
    public function an_admin_rejects_a_pending_application_with_the_trimmed_reason_and_the_applicant_gets_no_driver_role(): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => '  '.self::Reason.'  '])
            ->assertOk()
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', self::Reason)
            ->assertJsonPath('data.applicant.id', $application->user_id)
            ->assertJsonMissingPath('data.licence_image');

        $application->refresh();
        $this->assertSame(DriverApplicationStatus::Rejected, $application->status);
        $this->assertSame(self::Reason, $application->rejection_reason);
        $this->assertFalse($application->user->hasRole(Role::Driver));
    }

    #[Test]
    public function a_rejection_leaves_one_audit_entry_with_the_admin_the_application_and_the_status_and_reason_before_and_after(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => self::Reason])
            ->assertOk();

        $entry = AuditEntry::query()->sole();
        $this->assertSame($admin->id, $entry->admin_id);
        $this->assertSame('driver_application.rejected', $entry->action);
        $this->assertSame($application->getMorphClass(), $entry->record_type);
        $this->assertSame($application->id, $entry->record_id);
        $this->assertSame(['status' => 'pending', 'rejection_reason' => null], $entry->original);
        $this->assertSame(['status' => 'rejected', 'rejection_reason' => self::Reason], $entry->changes);
    }

    #[Test]
    #[DataProvider('invalidReasonProvider')]
    public function an_invalid_reason_is_unprocessable_and_changes_nothing_and_sends_no_email(mixed $reason): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => $reason])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rejection_reason']);

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
        $this->assertSame(0, AuditEntry::query()->count());
        Notification::assertNothingSent();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidReasonProvider(): array
    {
        return [
            'a missing reason' => [null],
            'a reason of only spaces' => ['   '],
            'a reason over 1000 characters' => [str_repeat('a', 1001)],
        ];
    }

    #[Test]
    #[TestWith(['approved'])]
    #[TestWith(['rejected'])]
    public function rejecting_a_decided_application_is_a_conflict_and_leaves_no_audit_entry_and_sends_no_email(string $state): void
    {
        $application = DriverApplication::factory()->{$state}()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => self::Reason])
            ->assertConflict()
            ->assertJsonPath('message', (new ApplicationNotPendingException)->getMessage());

        $this->assertSame($state, $application->refresh()->status->value);
        $this->assertSame(0, AuditEntry::query()->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function a_second_rejection_after_the_first_committed_is_a_conflict_and_leaves_one_audit_entry_and_one_email(): void
    {
        $application = DriverApplication::factory()->create();
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        $this->withToken($token)
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => self::Reason])
            ->assertOk();

        $this->withToken($token)
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => 'Another reason.'])
            ->assertConflict();

        $this->assertSame(self::Reason, $application->refresh()->rejection_reason);
        $this->assertSame(1, AuditEntry::query()->count());
        Notification::assertSentToTimes($application->user, DriverApplicationDecidedNotification::class, 1);
    }

    #[Test]
    public function an_admin_rejecting_their_own_application_is_forbidden_and_changes_nothing_and_sends_no_email(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $application = DriverApplication::factory()->for($admin)->create();

        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => self::Reason])
            ->assertForbidden()
            ->assertJsonPath('message', (new OwnApplicationException)->getMessage());

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
        $this->assertSame(0, AuditEntry::query()->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function a_failed_status_save_leaves_no_audit_entry_and_sends_no_email(): void
    {
        $application = DriverApplication::factory()->create();
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        DriverApplication::saving(fn () => throw new RuntimeException('The status save failed.'));

        $this->withToken($token)
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => self::Reason])
            ->assertServerError();

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
        $this->assertSame(0, AuditEntry::query()->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function a_rejected_applicant_can_apply_again(): void
    {
        $application = DriverApplication::factory()->create();
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => self::Reason])
            ->assertOk();

        Sanctum::actingAs($application->user);
        $this->postJson(route('driver-application.store'), [
            'vehicle_plate' => $application->vehicle_plate,
            'licence_number' => $application->licence_number,
            'licence_expires_at' => '2027-06-30',
            'licence_image' => UploadedFile::fake()->image('licence.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->assertSame(2, $application->user->driverApplications()->count());
    }

    #[Test]
    public function an_unknown_application_is_not_found(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', 999999), ['rejection_reason' => self::Reason])
            ->assertNotFound();
    }

    #[Test]
    public function a_rider_on_the_admin_panel_is_forbidden(): void
    {
        $application = DriverApplication::factory()->create();

        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->postJson(route('admin.driver-applications.reject', $application), ['rejection_reason' => self::Reason])
            ->assertForbidden();

        $this->assertSame(DriverApplicationStatus::Pending, $application->refresh()->status);
    }

    #[Test]
    public function a_request_without_a_credential_is_unauthenticated(): void
    {
        $this->postJson(route('admin.driver-applications.reject', DriverApplication::factory()->create()), ['rejection_reason' => self::Reason])
            ->assertUnauthorized();
    }

    private function userWithRole(Role $role): User
    {
        return GrantRole::make()->handle(User::factory()->create(), $role);
    }

    private function tokenFor(User $user, Channel $channel): string
    {
        return $user->createToken('app', [$channel->value])->plainTextToken;
    }
}
