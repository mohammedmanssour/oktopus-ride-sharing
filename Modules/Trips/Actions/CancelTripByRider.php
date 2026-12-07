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
 * The rider cancels their trip while it is requested, matched or en route, with the reason rider_cancelled.
 *
 * A user who is not the trip's rider gets the same not-found error as a missing trip.
 */
class CancelTripByRider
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
    public function handle(User $rider, Trip $trip): Trip
    {
        TripMoveGuard::ensureTripRider($trip, $rider);
        $trip->setRelation('rider', $rider);

        return CancelTrip::make()->handle($trip, TripCancellationReason::RiderCancelled);
    }
}
