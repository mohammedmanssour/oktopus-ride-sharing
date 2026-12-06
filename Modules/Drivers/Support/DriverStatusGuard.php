<?php

namespace Modules\Drivers\Support;

use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\DriverOfflineException;

/**
 * The one place that refuses a driver for their status. A refused offline driver gets
 * DriverOfflineException; a refused busy driver gets DriverBusyException.
 */
class DriverStatusGuard
{
    /**
     * Refuses a move DriverStatus does not allow. Staying in the same status passes: it is a no-op.
     *
     * @throws DriverOfflineException
     * @throws DriverBusyException
     */
    public static function ensureCanMoveTo(DriverStatus $current, DriverStatus $target): void
    {
        if ($current !== $target && ! $current->canMoveTo($target)) {
            throw self::refusalFor($current);
        }
    }

    /**
     * Refuses a driver who is not in one of the allowed statuses.
     *
     * @throws DriverOfflineException
     * @throws DriverBusyException
     */
    public static function ensureInAny(DriverStatus $current, DriverStatus ...$allowed): void
    {
        if (! in_array($current, $allowed, true)) {
            throw self::refusalFor($current);
        }
    }

    /**
     * An online driver may move to every other status and every caller allows online,
     * so only offline and busy drivers are refused.
     */
    private static function refusalFor(DriverStatus $current): DriverOfflineException|DriverBusyException
    {
        return $current === DriverStatus::Busy ? new DriverBusyException : new DriverOfflineException;
    }
}
