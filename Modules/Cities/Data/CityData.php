<?php

namespace Modules\Cities\Data;

use Modules\Shared\Support\Percentage;
use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A new city and its first tariff. Fares are in minor units of the currency.
 */
class CityData
{
    use AsDTO;

    public string $name;

    /** @var non-empty-string an ISO 4217 code from config('cities.currencies') */
    public string $currency;

    public int $base_fare;

    public int $per_km_fare;

    public int $per_minute_fare;

    public int $minimum_fare;

    public Percentage $platform_fee;

    public function setPlatformFee(int|float|string|Percentage $platformFee): void
    {
        $this->platform_fee = $platformFee instanceof Percentage
            ? $platformFee
            : Percentage::fromPercent($platformFee);
    }
}
