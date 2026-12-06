<?php

namespace Modules\Trips\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Support\DriverStatusGuard;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\OpenTripAsRiderException;
use Modules\Trips\Exceptions\OwnTripException;
use Modules\Trips\Exceptions\TripNoLongerAvailableException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;

/**
 * An online driver accepts a requested trip: the trip becomes matched with the driver and matched_at,
 * and the driver becomes busy, in one transaction. When the busy mark fails, the trip stays requested.
 * When several drivers accept at once, exactly one wins: the others get TripNoLongerAvailableException and stay online.
 *
 * The checks run in this order: the trip is requested (else the same not-found error as a missing trip,
 * so the answer does not tell whether it exists); the driver is not its rider; the driver has no open trip
 * as a rider; the driver is online.
 */
class MatchTrip
{
    use AsFake,
        AsObject;

    /**
     * @throws ModelNotFoundException<Trip>
     * @throws OwnTripException
     * @throws OpenTripAsRiderException
     * @throws DriverOfflineException
     * @throws DriverBusyException
     * @throws ParallelStatusChangeException
     * @throws TripNoLongerAvailableException
     */
    public function handle(User $driver, Trip $trip): Trip
    {
        if (! $trip->isRequested()) {
            throw (new ModelNotFoundException)->setModel(Trip::class, [$trip->id]);
        }

        if ($trip->rider_id === $driver->id) {
            throw new OwnTripException;
        }

        if ($driver->hasOpenTrip()) {
            throw new OpenTripAsRiderException;
        }

        DriverStatusGuard::ensureInAny($driver->currentStatus()->status, DriverStatus::Online);

        return DB::transaction(function () use ($driver, $trip): Trip {
            ChangeDriverStatus::make()->handle($driver, DriverStatus::Busy);

            $this->writeTheMatch($driver, $trip);

            return $trip->setRelation('driver', $driver);
        });
    }

    /**
     * One conditional update on the status "requested": the changed rows decide the winner. It runs last in the
     * transaction, because Postgres makes a parallel update of the same row wait until this transaction ends.
     *
     * @throws TripNoLongerAvailableException
     */
    private function writeTheMatch(User $driver, Trip $trip): void
    {
        $match = [
            'status' => TripStatus::Matched,
            'driver_id' => $driver->id,
            'matched_at' => now(),
        ];

        $matched = Trip::query()
            ->whereKey($trip->id)
            ->status(TripStatus::Requested)
            ->update($match) === 1;

        if (! $matched) {
            throw new TripNoLongerAvailableException;
        }

        $trip->fill($match)->syncOriginal();
    }
}
