<?php

namespace Modules\Trips\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;

/**
 * Tells the rider that their trip was cancelled, and why. It is queued, so a failed send is retried on its own
 * and never undoes or repeats the cancel.
 */
class TripCancelledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Trip $trip) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{trip_id: int, cancellation_reason: ?string}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'trip_id' => $this->trip->id,
            'cancellation_reason' => $this->trip->cancellation_reason?->value,
        ];
    }
}
