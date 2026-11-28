<?php

namespace Modules\Cities\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A city's name and the prices of its tariff.
 */
class CityData
{
    use AsDTO;

    public string $name;

    public TariffData $tariff;
}
