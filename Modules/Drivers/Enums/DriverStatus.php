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

    /**
     * The allowed moves: offline → online; online → offline or busy (a match); busy → online (the trip ends).
     * Staying in the same status is not a move.
     */
    public function canMoveTo(self $target): bool
    {
        return in_array($target, match ($this) {
            self::Offline => [self::Online],
            self::Online => [self::Offline, self::Busy],
            self::Busy => [self::Online],
        }, true);
    }
}
