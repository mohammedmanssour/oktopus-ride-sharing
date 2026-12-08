<?php

namespace Modules\Trips\Concerns;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Models\Trip;

/**
 * The trips a user requested as a rider.
 *
 * @property-read Collection<int, Trip> $trips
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

    /**
     * Whether the rider has a completed trip that is not fully paid. It loads the rider's trips and their
     * payments when they are not loaded.
     */
    public function hasUnpaidTrips(): bool
    {
        $this->loadMissing('trips.payments');

        return $this->trips->contains(fn (Trip $trip): bool => $trip->status === TripStatus::Completed && ! $trip->is_fully_paid);
    }
}
