<?php

namespace Modules\Cities\Data;

use Modules\Shared\Support\Money;
use Modules\Shared\Support\Percentage;
use MohammedManssour\DTO\Concerns\AsDTO;
use Money\Currency;

/**
 * The prices of one tariff. Fares are Money in the tariff's currency, so the
 * currency must be given before the fares.
 */
class TariffData
{
    use AsDTO;

    /** @var non-empty-string an ISO 4217 code from config('cities.currencies') */
    public string $currency;

    public Money $base_fare;

    public Money $per_km_fare;

    public Money $per_minute_fare;

    public Money $minimum_fare;

    public Percentage $platform_fee;

    public function setBaseFare(int|Money $baseFare): void
    {
        $this->base_fare = $this->money($baseFare);
    }

    public function setPerKmFare(int|Money $perKmFare): void
    {
        $this->per_km_fare = $this->money($perKmFare);
    }

    public function setPerMinuteFare(int|Money $perMinuteFare): void
    {
        $this->per_minute_fare = $this->money($perMinuteFare);
    }

    public function setMinimumFare(int|Money $minimumFare): void
    {
        $this->minimum_fare = $this->money($minimumFare);
    }

    public function setPlatformFee(int|float|string|Percentage $platformFee): void
    {
        $this->platform_fee = $platformFee instanceof Percentage
            ? $platformFee
            : Percentage::fromPercent($platformFee);
    }

    /**
     * The tariff's attributes with Money and Percentage kept as objects, ready for Tariff::create().
     *
     * @return array{currency: string, base_fare: Money, per_km_fare: Money, per_minute_fare: Money, minimum_fare: Money, platform_fee: Percentage}
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'base_fare' => $this->base_fare,
            'per_km_fare' => $this->per_km_fare,
            'per_minute_fare' => $this->per_minute_fare,
            'minimum_fare' => $this->minimum_fare,
            'platform_fee' => $this->platform_fee,
        ];
    }

    /**
     * Minor units become Money in this tariff's currency.
     */
    private function money(int|Money $fare): Money
    {
        return $fare instanceof Money ? $fare : Money::fromInt($fare, new Currency($this->currency));
    }
}
