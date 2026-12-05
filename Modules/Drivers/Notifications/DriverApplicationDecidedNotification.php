<?php

namespace Modules\Drivers\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Models\User;

/**
 * Tells the applicant that an admin decided their driver application: approved, or rejected with the reason.
 */
class DriverApplicationDecidedNotification extends Notification
{
    use Queueable;

    /**
     * @param  DriverApplication  $application  the decided application, approved or rejected
     */
    public function __construct(public readonly DriverApplication $application) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)->greeting("Hello {$notifiable->name},");

        if ($this->application->status === DriverApplicationStatus::Approved) {
            return $message
                ->subject('Your driver application is approved')
                ->line('Your application to become a driver is approved. You are now a driver.');
        }

        return $message
            ->subject('Your driver application is rejected')
            ->line('Your application to become a driver is rejected for this reason:')
            ->line((string) $this->application->rejection_reason)
            ->line('You may apply again.');
    }
}
