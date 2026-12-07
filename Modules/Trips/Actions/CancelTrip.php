<?php

namespace Modules\Trips\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Support\TripMoveGuard;

/**
 * A person in the trip ends it before the pickup: the trip becomes cancelled with cancelled_at and the reason,
 * keeps its driver, and the driver goes back online, in one transaction. A requested trip has no driver to release.
 *
 * CancelTripByRider and CancelTripByDriver check who asks; this Action does the cancel. A trip in progress or
 * ended gives TripMoveNotAllowedException. When a parallel move changed the trip after it was loaded, the cancel
 * does not try again: it gives TripMoveNotAllowedException and its driver release rolls back.
 */
class CancelTrip
{
    use AsFake,
        AsObject;

    /**
     * @throws TripMoveNotAllowedException
     * @throws DriverOfflineException
     * @throws DriverBusyException
     * @throws ParallelStatusChangeException
     */
    public function handle(Trip $trip, TripCancellationReason $reason): Trip
    {
        TripMoveGuard::ensureCanMoveTo($trip, TripStatus::Cancelled);

        $driver = $trip->driver;

        return DB::transaction(function () use ($trip, $reason, $driver): Trip {
            if ($driver) {
                ChangeDriverStatus::make()->handle($driver, DriverStatus::Online);
            }

            $this->writeTheCancellation($trip, $reason);

            return $trip;
        });
    }

    /**
     * One conditional update on the status the trip was loaded with. It runs last in the transaction, as the
     * completion does, so a parallel move waits only until this transaction ends.
     *
     * @throws TripMoveNotAllowedException
     */
    private function writeTheCancellation(Trip $trip, TripCancellationReason $reason): void
    {
        $cancelled = $trip->moveTo(TripStatus::Cancelled, [
            'cancelled_at' => now(),
            'cancellation_reason' => $reason,
        ]);

        if (! $cancelled) {
            throw new TripMoveNotAllowedException(TripStatus::Cancelled);
        }
    }
}
