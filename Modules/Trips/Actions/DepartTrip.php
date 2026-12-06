<?php

namespace Modules\Trips\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Support\TripMoveGuard;
use Modules\Users\Models\User;

/**
 * The trip's driver leaves for the pickup point: a matched trip becomes en route and stores departed_at.
 *
 * A user who is not the trip's driver gets the same not-found error as a missing trip. A trip that is not
 * matched, also one a parallel departure moved first, gives TripMoveNotAllowedException.
 */
class DepartTrip
{
    use AsFake,
        AsObject;

    /**
     * @throws ModelNotFoundException<Trip>
     * @throws TripMoveNotAllowedException
     */
    public function handle(User $driver, Trip $trip): Trip
    {
        TripMoveGuard::ensureTripDriver($trip, $driver);
        $trip->setRelation('driver', $driver);
        TripMoveGuard::ensureCanMoveTo($trip, TripStatus::EnRoute);

        if (! $trip->moveTo(TripStatus::EnRoute, ['departed_at' => now()])) {
            throw new TripMoveNotAllowedException(TripStatus::EnRoute);
        }

        return $trip;
    }
}
