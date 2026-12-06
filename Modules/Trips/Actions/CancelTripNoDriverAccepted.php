<?php

namespace Modules\Trips\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Models\Trip;

/**
 * Cancels a requested trip that no driver accepted during the search for drivers, with the reason no_driver_accepted.
 *
 * A trip that is not requested, such as one already cancelled, is left as it is. The cancel is one
 * conditional update on the status "requested", so a trip a driver accepted in the meantime stays matched.
 */
class CancelTripNoDriverAccepted
{
    use AsFake,
        AsObject;

    /**
     * @return bool whether this call cancelled the trip
     */
    public function handle(Trip $trip): bool
    {
        if (! $trip->isRequested()) {
            return false;
        }

        $cancellation = [
            'status' => TripStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => TripCancellationReason::NoDriverAccepted,
        ];

        $cancelled = Trip::query()
            ->whereKey($trip->id)
            ->status(TripStatus::Requested)
            ->update($cancellation) === 1;

        if ($cancelled) {
            $trip->fill($cancellation)->syncOriginal();
        }

        return $cancelled;
    }
}
