<?php

namespace Modules\Trips\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;

/**
 * The receipt of a completed trip that is fully paid, for its rider: the distance, the estimate, the final
 * fare and the payment status. The amounts are formatted from minor units, with no float.
 */
class TripReceiptNotification extends Notification
{
    use Queueable;

    /**
     * @param  Trip  $trip  the completed trip that is fully paid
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
        return (new MailMessage)
            ->subject('The receipt for your trip')
            ->greeting("Hello {$notifiable->name},")
            ->line('Thank you for your trip.')
            ->line("Distance: {$this->distance()}")
            ->line("Estimate: {$this->trip->estimate->format()}")
            ->line("Final fare: {$this->trip->final_fare->format()}")
            ->line('Payment status: Paid');
    }

    /**
     * The distance in kilometres with one decimal, such as "12.3 km".
     */
    private function distance(): string
    {
        return number_format($this->trip->distance_metres / 1000, 1).' km';
    }
}
