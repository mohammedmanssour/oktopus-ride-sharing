<?php

namespace Modules\Trips\Enums;

/**
 * Why a trip was cancelled: the rider cancelled it, the driver cancelled it, or no driver accepted it.
 */
enum TripCancellationReason: string
{
    case NoDriverAccepted = 'no_driver_accepted';
    case RiderCancelled = 'rider_cancelled';
    case DriverCancelled = 'driver_cancelled';

    /**
     * The reason as the rider's trip shows it.
     *
     * @return array{code: string, message: string}
     */
    public function transform(): array
    {
        return [
            'code' => $this->value,
            'message' => $this->message(),
        ];
    }

    /**
     * The text the rider's trip shows for the reason.
     */
    public function message(): string
    {
        return match ($this) {
            self::NoDriverAccepted => 'No driver accepted your trip. Try again later.',
            self::RiderCancelled => 'You cancelled the trip.',
            self::DriverCancelled => 'Your driver cancelled the trip. Request a new trip.',
        };
    }
}
