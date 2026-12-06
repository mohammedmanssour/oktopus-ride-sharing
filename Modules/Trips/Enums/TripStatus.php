<?php

namespace Modules\Trips\Enums;

enum TripStatus: string
{
    case Requested = 'requested';
    case Matched = 'matched';
    case EnRoute = 'en_route';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * An open trip is one not completed and not cancelled. A rider has one open trip at most.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Requested, self::Matched, self::EnRoute, self::InProgress];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
