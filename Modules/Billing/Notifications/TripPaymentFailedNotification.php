<?php

namespace Modules\Billing\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;

/**
 * Tells the rider that the payment for a completed trip failed, and how much the trip still owes.
 */
class TripPaymentFailedNotification extends Notification
{
    use Queueable;

    /**
     * @param  Trip  $trip  the completed trip that is not fully paid
     */
    public function __construct(public readonly Trip $trip) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $owed = $this->trip->final_fare->subtract($this->trip->getPaidAmount());

        return (new MailMessage)
            ->subject('The payment for your trip failed')
            ->greeting("Hello {$notifiable->name},")
            ->line("We could not take {$owed->format()} for your trip from your payment method.")
            ->line('Pay for this trip before you request a new trip.');
    }
}
