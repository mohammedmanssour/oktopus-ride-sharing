<?php

namespace Modules\Trips\Enums;

/**
 * Why a trip was cancelled. Step 18 adds the rider and driver reasons.
 */
enum TripCancellationReason: string
{
    case NoDriverAccepted = 'no_driver_accepted';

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
        };
    }
}
