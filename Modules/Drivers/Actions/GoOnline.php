<?php

namespace Modules\Drivers\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Data\DriverStatusData;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Support\DriverStatusGuard;
use Modules\Users\Models\User;

/**
 * The driver app's go online. DriverStatus allows busy → online, but that move belongs to the end of
 * the trip, so a busy driver is refused here. Every other case is ChangeDriverStatus to online.
 */
class GoOnline
{
    use AsFake,
        AsObject;

    /**
     * @throws DriverBusyException
     * @throws ParallelStatusChangeException
     */
    public function handle(User $driver): DriverStatusData
    {
        DriverStatusGuard::ensureInAny($driver->currentStatus()->status, DriverStatus::Offline, DriverStatus::Online);

        return ChangeDriverStatus::make()->handle($driver, DriverStatus::Online);
    }
}
