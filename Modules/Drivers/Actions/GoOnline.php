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
 * A driver goes online: an offline driver gets an online row that replaces their newest row,
 * and a parallel change gives ParallelStatusChangeException.
 * An online driver stays as they are, with no new row, so a retry is safe. A busy driver is refused.
 */
class GoOnline
{
    use AsFake,
        AsObject;

    public function handle(User $driver): DriverStatusData
    {
        $latest = $driver->latestDriverStatusChange()->first();
        $current = DriverStatusData::fromLatestChange($latest);

        return match ($current->status) {
            DriverStatus::Online => $current,
            DriverStatus::Busy => throw new DriverBusyException,
            DriverStatus::Offline => DriverStatusData::fromLatestChange(
                DriverStatusChange::replace($driver, $latest, DriverStatus::Online),
            ),
        };
    }
}
