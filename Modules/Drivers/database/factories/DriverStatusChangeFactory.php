<?php

namespace Modules\Drivers\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;

/**
 * Makes a driver's first status row, online. Pass previous_id to chain a row after another.
 *
 * @extends Factory<DriverStatusChange>
 */
class DriverStatusChangeFactory extends Factory
{
    protected $model = DriverStatusChange::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'previous_id' => null,
            'status' => DriverStatus::Online,
        ];
    }

    public function online(): static
    {
        return $this->state(['status' => DriverStatus::Online]);
    }

    public function offline(): static
    {
        return $this->state(['status' => DriverStatus::Offline]);
    }

    public function busy(): static
    {
        return $this->state(['status' => DriverStatus::Busy]);
    }

    /**
     * The row that replaces the given row, for the same driver.
     */
    public function after(DriverStatusChange $previous): static
    {
        return $this->state([
            'user_id' => $previous->user_id,
            'previous_id' => $previous->id,
        ]);
    }
}
