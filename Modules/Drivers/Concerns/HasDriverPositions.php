<?php

namespace Modules\Drivers\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Drivers\Models\DriverPosition;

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
}
