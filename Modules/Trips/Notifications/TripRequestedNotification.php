<?php

namespace Modules\Trips\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;

/**
 * The trip notification: tells a nearby driver about a requested trip (ADR 0009). It gives the driver no
 * right to the trip, and it holds no rider identity.
 */
class TripRequestedNotification extends Notification
{
    use Queueable;

    /**
     * @param  int  $distanceMetres  the driver's straight-line distance to the pickup point, in whole metres
     */
    public function __construct(public readonly Trip $trip, public readonly int $distanceMetres) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{trip_id: int, pickup: array{latitude: float, longitude: float}, dropoff: array{latitude: float, longitude: float}, estimate: array<string, mixed>, estimate_is_approximate: bool, distance_metres: int}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'trip_id' => $this->trip->id,
            'pickup' => [
                'latitude' => $this->trip->pickup->latitude,
                'longitude' => $this->trip->pickup->longitude,
            ],
            'dropoff' => [
                'latitude' => $this->trip->dropoff->latitude,
                'longitude' => $this->trip->dropoff->longitude,
            ],
            'estimate' => $this->trip->estimate->transform(),
            'estimate_is_approximate' => $this->trip->estimate_is_approximate,
            'distance_metres' => $this->distanceMetres,
        ];
    }
}
