<?php

namespace Modules\Drivers\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Data\DriverStatusData;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;

/**
 * A driver goes offline: an online driver gets an offline row that replaces their newest row,
 * and a parallel change gives ParallelStatusChangeException.
 * An offline driver stays as they are, with no new row, so a retry is safe. A busy driver is refused.
 */
class GoOffline
{
    use AsFake,
        AsObject;

    public function handle(User $driver): DriverStatusData
    {
        $latest = $driver->latestDriverStatusChange()->first();
        $current = DriverStatusData::fromLatestChange($latest);

        return match ($current->status) {
            DriverStatus::Offline => $current,
            DriverStatus::Busy => throw new DriverBusyException,
            DriverStatus::Online => DriverStatusData::fromLatestChange(
                DriverStatusChange::replace($driver, $latest, DriverStatus::Offline),
            ),
        };
    }
}
