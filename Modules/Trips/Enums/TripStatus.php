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

    /**
     * The open trips that have a driver: matched, en route or in progress. Only then does the rider see the
     * driver's position.
     *
     * @return list<self>
     */
    public static function matchedAndOpen(): array
    {
        return [self::Matched, self::EnRoute, self::InProgress];
    }

    /**
     * The allowed moves, the one table every trip change follows: requested → matched or cancelled;
     * matched → en route or cancelled; en route → in progress or cancelled; in progress → completed.
     * A completed or cancelled trip moves no more. Staying in the same status is not a move.
     */
    public function canMoveTo(self $target): bool
    {
        return in_array($target, match ($this) {
            self::Requested => [self::Matched, self::Cancelled],
            self::Matched => [self::EnRoute, self::Cancelled],
            self::EnRoute => [self::InProgress, self::Cancelled],
            self::InProgress => [self::Completed],
            self::Completed, self::Cancelled => [],
        }, true);
    }

    /**
     * The status in words, for messages: "en route", not "en_route".
     */
    public function label(): string
    {
        return str_replace('_', ' ', $this->value);
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
