<?php

namespace Modules\Trips\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Trips\Enums\TripStatus;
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
     * The rider's open trip. A rider has one at most: the partial unique index enforces it.
     *
     * @return HasOne<Trip, $this>
     */
    public function openTrip(): HasOne
    {
        return $this->hasOne(Trip::class, 'rider_id')->whereIn('status', TripStatus::open());
    }

    public function hasOpenTrip(): bool
    {
        return $this->openTrip()->exists();
    }
}
