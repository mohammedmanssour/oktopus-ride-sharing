<?php

namespace Modules\Drivers\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * What an admin sends to reject a driver application: the rejection reason, trimmed.
 */
class DriverApplicationRejectionData
{
    use AsDTO;

    public string $rejection_reason;
}
