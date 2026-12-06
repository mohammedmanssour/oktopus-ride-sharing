<?php

namespace Modules\Trips\Support;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;

/**
 * The one place that refuses a driver's move of a trip after the match: departure, pickup and completion.
 */
class TripMoveGuard
{
    /**
     * Refuses a user who is not the trip's driver, such as another driver or the trip's rider, with the same
     * error as a missing trip, so the answer does not tell whether the trip exists.
     *
     * @throws ModelNotFoundException<Trip>
     */
    public static function ensureTripDriver(Trip $trip, User $driver): void
    {
        if ($trip->driver_id !== $driver->id) {
            throw (new ModelNotFoundException)->setModel(Trip::class, [$trip->id]);
        }
    }

    /**
     * Refuses a move that the table forbids from the trip's status.
     *
     * @throws TripMoveNotAllowedException
     */
    public static function ensureCanMoveTo(Trip $trip, TripStatus $target): void
    {
        if (! $trip->status->canMoveTo($target)) {
            throw new TripMoveNotAllowedException($target);
        }
    }
}
