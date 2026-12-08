<?php

namespace Modules\Trips\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Models\Payment;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Support\Money;
use Modules\Shared\Support\Point;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use Money\Currency;

/**
 * Makes a requested trip in Dubai, priced with its city's current tariff.
 *
 * @extends Factory<Trip>
 */
class TripFactory extends Factory
{
    protected $model = Trip::class;

    /**
     * The city comes first, so the tariff is its current tariff; the currency comes before the estimate.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rider_id' => User::factory(),
            'city_id' => City::factory(),
            'tariff_id' => fn (array $attributes): int => City::query()->whereKey($attributes['city_id'])->value('current_tariff_id'),
            'pickup' => Point::fromArray(['latitude' => 25.2048, 'longitude' => 55.2708]),
            'dropoff' => Point::fromArray(['latitude' => 25.1972, 'longitude' => 55.2744]),
            'distance_metres' => 917,
            'predicted_seconds' => 110,
            'currency' => fn (array $attributes): string => Tariff::query()->whereKey($attributes['tariff_id'])->value('currency'),
            'estimate' => fn (array $attributes): Money => Money::fromInt(fake()->numberBetween(1000, 5000), new Currency($attributes['currency'])),
            'estimate_is_approximate' => false,
            'status' => TripStatus::Requested,
        ];
    }

    /**
     * A trip priced from the straight-line distance, because the maps provider gave no journey.
     */
    public function approximate(): static
    {
        return $this->state(['estimate_is_approximate' => true, 'predicted_seconds' => null]);
    }

    public function requested(): static
    {
        return $this->state(['status' => TripStatus::Requested]);
    }

    /**
     * A trip a driver accepted: it has the driver and the time of the match.
     */
    public function matched(): static
    {
        return $this->state([
            'status' => TripStatus::Matched,
            'driver_id' => User::factory(),
            'matched_at' => now(),
        ]);
    }

    /**
     * A matched trip whose driver left for the pickup point.
     */
    public function enRoute(): static
    {
        return $this->matched()->state([
            'status' => TripStatus::EnRoute,
            'departed_at' => now(),
        ]);
    }

    /**
     * A trip whose rider got in.
     */
    public function inProgress(): static
    {
        return $this->enRoute()->state([
            'status' => TripStatus::InProgress,
            'picked_up_at' => now(),
        ]);
    }

    /**
     * A trip that ended, with its final fare.
     */
    public function completed(): static
    {
        return $this->inProgress()->state([
            'status' => TripStatus::Completed,
            'completed_at' => now(),
            'final_fare' => fn (array $attributes): Money => Money::fromInt(fake()->numberBetween(1000, 5000), new Currency($attributes['currency'])),
        ]);
    }

    /**
     * A completed trip whose final fare the rider paid with one succeeded payment.
     */
    public function paid(): static
    {
        return $this->completed()->afterCreating(function (Trip $trip): void {
            Payment::factory()->succeeded()->create(['trip_id' => $trip->id, 'amount' => $trip->final_fare]);
        });
    }

    /**
     * A trip cancelled because no driver accepted it during the search for drivers.
     */
    public function cancelled(): static
    {
        return $this->state([
            'status' => TripStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => TripCancellationReason::NoDriverAccepted,
        ]);
    }
}
