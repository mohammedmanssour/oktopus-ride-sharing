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
 * The rider gets in: an en route trip becomes in progress and stores picked_up_at, where the final fare's time starts.
 *
 * A user who is not the trip's driver gets the same not-found error as a missing trip. A trip that is not
 * en route, also one a parallel pickup moved first, gives TripMoveNotAllowedException.
 */
class PickUpTrip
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
        TripMoveGuard::ensureCanMoveTo($trip, TripStatus::InProgress);

        if (! $trip->moveTo(TripStatus::InProgress, ['picked_up_at' => now()])) {
            throw new TripMoveNotAllowedException(TripStatus::InProgress);
        }

        return $trip;
    }
}
