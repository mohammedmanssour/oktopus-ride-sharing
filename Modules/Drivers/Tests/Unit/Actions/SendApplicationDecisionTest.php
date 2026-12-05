<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Modules\Drivers\Actions\SendApplicationDecision;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Notifications\DriverApplicationDecidedNotification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendApplicationDecisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    #[Test]
    public function it_emails_the_applicant_that_the_application_is_approved(): void
    {
        $application = DriverApplication::factory()->approved()->create();

        SendApplicationDecision::make()->handle($application);

        $mail = $this->sentMail($application);
        $this->assertSame('Your driver application is approved', $mail->subject);
        $this->assertContains('Your application to become a driver is approved. You are now a driver.', $mail->introLines);
    }

    #[Test]
    public function it_emails_the_applicant_that_the_application_is_rejected_with_the_reason(): void
    {
        $application = DriverApplication::factory()->rejected()->create(['rejection_reason' => 'The licence image is blurred.']);

        SendApplicationDecision::make()->handle($application);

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
}
