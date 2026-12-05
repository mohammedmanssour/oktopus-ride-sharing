<?php

namespace Modules\Drivers\Tests\Unit\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Drivers\Events\DriverApplicationApproved;
use Modules\Drivers\Events\DriverApplicationRejected;
use Modules\Drivers\Listeners\NotifyApplicantOfDecision;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Notifications\DriverApplicationDecidedNotification;
use Modules\Shared\Events\AdminAction;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class NotifyApplicantOfDecisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    #[Test]
    public function it_is_queued_and_runs_only_after_the_commit(): void
    {
        $listener = new NotifyApplicantOfDecision;

        $this->assertInstanceOf(ShouldQueue::class, $listener);
        $this->assertInstanceOf(ShouldHandleEventsAfterCommit::class, $listener);
        $this->assertInstanceOf(ShouldQueueAfterCommit::class, $listener, 'A queued listener ignores ShouldHandleEventsAfterCommit; ShouldQueueAfterCommit makes it wait for the commit.');
    }

    #[Test]
    public function a_committed_decision_emails_the_applicant_once(): void
    {
        $application = DriverApplication::factory()->approved()->create();

        DB::transaction(fn () => event($this->approvedEvent($application)));

        Notification::assertSentToTimes($application->user, DriverApplicationDecidedNotification::class, 1);
    }

    #[Test]
    public function a_decision_whose_transaction_rolls_back_sends_no_email(): void
    {
        $application = DriverApplication::factory()->rejected()->create();

        try {
            DB::transaction(function () use ($application): void {
                event($this->rejectedEvent($application));

                throw new RuntimeException('The decision failed after its event.');
            });
        } catch (RuntimeException) {
        }

        Notification::assertNothingSent();
    }

    #[Test]
    public function it_emails_the_applicant_that_the_application_is_approved(): void
    {
        $application = DriverApplication::factory()->approved()->create();

        (new NotifyApplicantOfDecision)->handle($this->approvedEvent($application));

        $mail = $this->sentMail($application);
        $this->assertSame('Your driver application is approved', $mail->subject);
        $this->assertContains('Your application to become a driver is approved. You are now a driver.', $mail->introLines);
    }

    #[Test]
    public function it_emails_the_applicant_that_the_application_is_rejected_with_the_reason(): void
    {
        $application = DriverApplication::factory()->rejected()->create(['rejection_reason' => 'The licence image is blurred.']);

        (new NotifyApplicantOfDecision)->handle($this->rejectedEvent($application));

        $mail = $this->sentMail($application);
        $this->assertSame('Your driver application is rejected', $mail->subject);
        $this->assertContains('The licence image is blurred.', $mail->introLines);
    }

    private function sentMail(DriverApplication $application): MailMessage
    {
        Notification::assertSentToTimes($application->user, DriverApplicationDecidedNotification::class, 1);

        /** @var DriverApplicationDecidedNotification $notification */
        $notification = Notification::sent($application->user, DriverApplicationDecidedNotification::class)->sole();

        return $notification->toMail($application->user);
    }

    private function approvedEvent(DriverApplication $application): AdminAction
    {
        return new DriverApplicationApproved(User::factory()->create(), $application, $application->toAuditableArray(), []);
    }

    private function rejectedEvent(DriverApplication $application): AdminAction
    {
        return new DriverApplicationRejected(User::factory()->create(), $application, $application->toAuditableArray(), []);
    }
}
