<?php

namespace Modules\Trips\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Trips\Models\Trip;

/**
 * The trips a user drives as a driver.
 */
trait DrivesTrips
{
    /**
     * @return HasMany<Trip, $this>
     */
    public function drivenTrips(): HasMany
    {
        return $this->hasMany(Trip::class, 'driver_id');
    }

    /**
     * The trip the user accepted last, by matched_at, not by id: a driver can accept a trip requested before
     * one they already completed. Null for a user who never accepted a trip.
     *
     * @return HasOne<Trip, $this>
     */
    public function latestDrivenTrip(): HasOne
    {
        return $this->hasOne(Trip::class, 'driver_id')->latestOfMany('matched_at');
    }

    /**
     * Whether the user drives an open trip. A driver has one open trip at most, and it is the latest one: the busy
     * status refuses a new match until the trip ends.
     */
    public function hasOpenTripAsADriver(): bool
    {
        return (bool) $this->latestDrivenTrip?->status->isOpen();
    }
}
