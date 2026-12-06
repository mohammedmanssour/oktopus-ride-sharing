<?php

namespace Modules\Cities\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Support\Money;
use Modules\Shared\Support\Percentage;
use Money\Currency;

/**
 * @extends Factory<Tariff>
 */
class TariffFactory extends Factory
{
    protected $model = Tariff::class;

    /**
     * The currency comes first, so each fare is built in it.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'currency' => 'AED',
            'base_fare' => fn (array $attributes): Money => $this->money(fake()->numberBetween(300, 800), $attributes),
            'per_km_fare' => fn (array $attributes): Money => $this->money(fake()->numberBetween(100, 300), $attributes),
            'per_minute_fare' => fn (array $attributes): Money => $this->money(fake()->numberBetween(25, 100), $attributes),
            'minimum_fare' => fn (array $attributes): Money => $this->money(fake()->numberBetween(1000, 2000), $attributes),
            'platform_fee' => Percentage::fromPercent(fake()->numberBetween(5, 25)),
            'city_id' => City::factory(),
        ];
    }

    /**
     * The fares in minor units, in the tariff's currency.
     */
    public function fares(int $baseFare, int $perKmFare, int $perMinuteFare, int $minimumFare): static
    {
        return $this->state([
            'base_fare' => fn (array $attributes): Money => $this->money($baseFare, $attributes),
            'per_km_fare' => fn (array $attributes): Money => $this->money($perKmFare, $attributes),
            'per_minute_fare' => fn (array $attributes): Money => $this->money($perMinuteFare, $attributes),
            'minimum_fare' => fn (array $attributes): Money => $this->money($minimumFare, $attributes),
        ]);
    }

    /**
     * Makes the tariff its city's current tariff.
     */
    public function current(): static
    {
        return $this->afterCreating(function (Tariff $tariff): void {
            $tariff->city->currentTariff()->associate($tariff)->save();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function money(int $minorUnits, array $attributes): Money
    {
        return Money::fromInt($minorUnits, new Currency($attributes['currency']));
    }
}
