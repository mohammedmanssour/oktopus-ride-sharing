<?php

namespace Modules\Trips\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Support\TripMoveGuard;
use Modules\Users\Models\User;

/**
 * The driver cancels the trip they accepted while it is matched or en route, with the reason driver_cancelled.
 * The trip does not go back to requested: the rider requests a new trip.
 *
 * A user who is not the trip's driver gets the same not-found error as a missing trip. A requested trip has no
 * driver, so every driver gets not-found for it.
 */
class CancelTripByDriver
{
    use AsFake,
        AsObject;

    /**
     * @throws ModelNotFoundException<Trip>
     * @throws TripMoveNotAllowedException
     * @throws DriverOfflineException
     * @throws DriverBusyException
     * @throws ParallelStatusChangeException
     */
    public function handle(User $driver, Trip $trip): Trip
    {
        TripMoveGuard::ensureTripDriver($trip, $driver);
        $trip->setRelation('driver', $driver);

        return CancelTrip::make()->handle($trip, TripCancellationReason::DriverCancelled);
    }
}
