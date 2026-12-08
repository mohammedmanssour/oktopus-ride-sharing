<?php

namespace Modules\Trips\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Trips\Models\Trip;

/**
 * The trips a user requested as a rider.
 */
trait RequestsTrips
{
    /**
     * @return HasMany<Trip, $this>
     */
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class, 'rider_id');
    }

    /**
     * Whether the rider has an open trip. A rider has one at most: the partial unique index enforces it.
     */
    public function hasOpenTrip(): bool
    {
        return $this->trips->contains(fn (Trip $trip): bool => $trip->status->isOpen());
    }
}
