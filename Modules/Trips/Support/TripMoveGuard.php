<?php

namespace Modules\Trips\Support;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;

/**
 * The one place that refuses a move of a trip by a person in it: the driver's departure, pickup, completion and
 * cancel, and the rider's cancel.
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
        if (! $trip->isDriver($driver)) {
            throw (new ModelNotFoundException)->setModel(Trip::class, [$trip->id]);
        }
    }

    /**
     * Refuses a user who is not the trip's rider with the same error as a missing trip.
     *
     * @throws ModelNotFoundException<Trip>
     */
    public static function ensureTripRider(Trip $trip, User $rider): void
    {
        if (! $trip->isRider($rider)) {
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
