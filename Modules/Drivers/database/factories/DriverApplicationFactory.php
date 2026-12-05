<?php

namespace Modules\Drivers\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Models\User;

/**
 * Makes a pending application with a licence valid for a year.
 *
 * @extends Factory<DriverApplication>
 */
class DriverApplicationFactory extends Factory
{
    protected $model = DriverApplication::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'vehicle_plate' => Str::upper(fake()->bothify('??#####')),
            'licence_number' => Str::upper(fake()->unique()->bothify('LIC######')),
            'licence_expires_at' => now()->addYear()->toDateString(),
            'licence_image' => Str::random(40).'.jpg',
            'status' => DriverApplicationStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(['status' => DriverApplicationStatus::Approved]);
    }

    public function rejected(): static
    {
        return $this->state([
            'status' => DriverApplicationStatus::Rejected,
            'rejection_reason' => fake()->sentence(),
        ]);
    }
}
