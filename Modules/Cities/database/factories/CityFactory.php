<?php

namespace Modules\Cities\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;

/**
 * Makes a city that points to its own current tariff.
 *
 * @extends Factory<City>
 */
class CityFactory extends Factory
{
    protected $model = City::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (City $city): void {
            if ($city->current_tariff_id) {
                return;
            }

            $city->currentTariff()->associate(Tariff::factory()->for($city)->create())->save();
        });
    }
}
