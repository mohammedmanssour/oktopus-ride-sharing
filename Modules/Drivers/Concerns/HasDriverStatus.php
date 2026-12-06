<?php

namespace Modules\Drivers\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Drivers\Data\DriverStatusData;
use Modules\Drivers\Models\DriverPosition;
use Modules\Drivers\Models\DriverStatusChange;

/**
 * A driver's status history (docs/adr/0007-driver-status-is-an-insert-only-history.md) and position history.
 * The newest row is the driver status; a driver with no row is offline.
 */
trait HasDriverStatus
{
    /**
     * @return HasMany<DriverStatusChange, $this>
     */
    public function driverStatusChanges(): HasMany
    {
        return $this->hasMany(DriverStatusChange::class);
    }

    /**
     * The newest row of the status history. Ids grow with each insert, so the highest id is the newest.
     *
     * @return HasOne<DriverStatusChange, $this>
     */
    public function currentDriverStatus(): HasOne
    {
        return $this->hasOne(DriverStatusChange::class)->latestOfMany();
    }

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
     * The driver status and the time it started, read from the loaded newest row.
     * Offline with no start time when the driver has no row.
     */
    public function currentStatus(): DriverStatusData
    {
        return DriverStatusData::fromLatestChange($this->currentDriverStatus);
    }
}
