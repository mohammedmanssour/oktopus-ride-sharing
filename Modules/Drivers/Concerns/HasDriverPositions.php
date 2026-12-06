<?php

namespace Modules\Drivers\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Drivers\Models\DriverPosition;
use Modules\Shared\Support\Point;

/**
 * A driver's position history. The newest row is the driver's position.
 */
trait HasDriverPositions
{
    /**
     * @return HasMany<DriverPosition, $this>
     */
    public function driverPositions(): HasMany
    {
        return $this->hasMany(DriverPosition::class);
    }

    /**
     * The driver's position: the newest row of the position history, null when they never sent one.
     * Ids grow with each insert, so the highest id is the newest.
     *
     * @return HasOne<DriverPosition, $this>
     */
    public function currentDriverPosition(): HasOne
    {
        return $this->hasOne(DriverPosition::class)->latestOfMany();
    }

    /**
     * Adds distance_metres: the straight-line distance from the driver's newest position to the point, in metres
     * (not rounded). Null for a driver who never sent a position.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withDistanceMetersToPoint(Builder $query, Point $point): void
    {
        $query->addSelect(['distance_metres' => DriverPosition::query()
            ->selectDistanceMetresTo($point)
            ->whereColumn('driver_positions.user_id', $this->qualifyColumn('id'))
            ->latest('id')
            ->limit(1),
        ]);
    }
}
