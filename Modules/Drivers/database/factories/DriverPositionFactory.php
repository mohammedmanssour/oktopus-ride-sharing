<?php

namespace Modules\Drivers\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Drivers\Models\DriverPosition;
use Modules\Users\Models\User;

/**
 * Makes one row of a driver's position history, received now. Pass created_at to set the time.
 *
 * @extends Factory<DriverPosition>
 */
class DriverPositionFactory extends Factory
{
    protected $model = DriverPosition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
        ];
    }
}
