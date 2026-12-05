<?php

namespace Modules\Drivers\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Models\DriverApplication;

/**
 * The driver applications a user has sent. A rejected application stays; applying again adds a new one.
 */
trait HasDriverApplications
{
    /**
     * @return HasMany<DriverApplication, $this>
     */
    public function driverApplications(): HasMany
    {
        return $this->hasMany(DriverApplication::class);
    }

    /**
     * The driver profile: the user's approved application, or null when they have none.
     * There is no drivers table (docs/adr/0006-driver-profile-is-the-approved-application.md);
     * the driver_applications_approved_user_unique index keeps it to one row.
     *
     * @return HasOne<DriverApplication, $this>
     */
    public function driverProfile(): HasOne
    {
        return $this->hasOne(DriverApplication::class)->where('status', DriverApplicationStatus::Approved);
    }
}
