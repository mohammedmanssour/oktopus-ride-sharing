<?php

namespace Modules\Trips\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Trips\Data\NearbyDriverData;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;

/**
 * The nearby drivers of a trip, each with their distance to the pickup point, in one SQL query.
 *
 * A nearby driver is online, has a licence valid today (the active-driver rule), has a position that is not
 * stale, is within trips.matching.radius_metres of the pickup in straight-line distance, is not the rider of
 * the trip, and has no open trip as a rider. Only the newest position and the newest status count (the newest()
 * scopes, one index lookup each, not latestOfMany(), which groups the whole history). No PostGIS (ADR 0009).
 */
class FindNearbyDrivers
{
    use AsFake,
        AsObject;

    /**
     * @return Collection<int, NearbyDriverData>
     */
    public function handle(Trip $trip): Collection
    {
        $radiusMetres = config('trips.matching.radius_metres');

        return User::query()
            ->withDistanceMetersToPoint($trip->pickup)
            ->whereHas('driverStatusChanges', fn (Builder $status) => $status->newest()->status(DriverStatus::Online))
            ->whereHas('driverPositions', fn (Builder $position) => $position->newest()->recent()->withinMetresOf($trip->pickup, $radiusMetres))
            ->whereHas('driverProfile', fn (Builder $profile) => $profile->whereHasValidLicense())
            ->whereDoesntHave('trips', fn (Builder $trips) => $trips->open())
            ->where('users.id', '!=', $trip->rider_id)
            ->get()
            ->map(fn (User $driver): NearbyDriverData => NearbyDriverData::fromArray([
                'driver' => $driver,
                'distance_metres' => (int) round((float) $driver->getAttribute('distance_metres')),
            ]));
    }
}
