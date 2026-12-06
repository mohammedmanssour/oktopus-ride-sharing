<?php

namespace Modules\Drivers\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Drivers\Data\DriverStatusData;
use Modules\Drivers\Models\DriverStatusChange;

/**
 * A driver's status history (docs/adr/0007-driver-status-is-an-insert-only-history.md).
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
     * The driver status and the time it started, read from the newest row, loaded once and reused.
     * Offline with no start time when the driver has no row.
     */
    public function currentStatus(): DriverStatusData
    {
        return DriverStatusData::fromModel($this->currentDriverStatus);
    }
}
