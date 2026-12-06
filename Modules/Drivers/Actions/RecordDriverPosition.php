<?php

namespace Modules\Drivers\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Data\DriverPositionData;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Models\DriverPosition;
use Modules\Users\Models\User;

/**
 * An online or busy driver's position adds a row to their position history,
 * with the server time as created_at. An offline driver is refused.
 */
class RecordDriverPosition
{
    use AsFake,
        AsObject;

    /**
     * @throws DriverOfflineException
     */
    public function handle(User $driver, DriverPositionData $data): DriverPosition
    {
        $current = $driver->currentStatus();

        if ($current->status === DriverStatus::Offline) {
            throw new DriverOfflineException;
        }

        return $driver->driverPositions()->create([
            'latitude' => $data->latitude,
            'longitude' => $data->longitude,
        ]);
    }
}
