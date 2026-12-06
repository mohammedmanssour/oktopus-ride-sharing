<?php

namespace Modules\Drivers\Enums;

/**
 * What a driver is doing now. A driver with no status history is offline.
 */
enum DriverStatus: string
{
    case Offline = 'offline';
    case Online = 'online';
    case Busy = 'busy';
}
