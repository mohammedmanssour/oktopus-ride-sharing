<?php

namespace Modules\Drivers\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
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
}
