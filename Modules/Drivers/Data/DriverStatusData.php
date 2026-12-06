<?php

namespace Modules\Drivers\Data;

use Carbon\CarbonInterface;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverStatusChange;
use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A driver status and since when it holds: the newest row of the status history.
 * since is null for a driver with no row, who is offline.
 */
class DriverStatusData
{
    use AsDTO;

    public DriverStatus $status;

    public ?CarbonInterface $since;

    public static function fromLatestChange(?DriverStatusChange $latest): static
    {
        return static::fromArray([
            'status' => $latest?->status ?? DriverStatus::Offline,
            'since' => $latest?->created_at,
        ]);
    }
}
