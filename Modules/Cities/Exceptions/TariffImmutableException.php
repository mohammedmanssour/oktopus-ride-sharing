<?php

namespace Modules\Cities\Exceptions;

use LogicException;

/**
 * A tariff row is never updated: a price change inserts a new tariff. See docs/adr/0003-immutable-tariffs.md.
 */
class TariffImmutableException extends LogicException
{
    public static function cannotUpdate(int $tariffId): self
    {
        return new self("Tariff [{$tariffId}] cannot be updated. Create a new tariff instead.");
    }
}
