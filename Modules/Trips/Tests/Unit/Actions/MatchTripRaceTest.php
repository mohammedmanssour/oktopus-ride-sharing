<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Actions\MatchTrip;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripNoLongerAvailableException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Support\RunsInParallelProcesses;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Real parallel accepts: each driver matches in their own process and database connection, so Postgres decides.
 */
class MatchTripRaceTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
        DatabaseTruncation,
        RunsInParallelProcesses;

    private const int Drivers = 50;

    private const string Won = 'won';

    #[Test]
    public function fifty_parallel_accepts_give_one_winner_one_busy_driver_one_authorization_and_fortynine_online_losers(): void
    {
        $trip = $this->requestedTrip();
        $drivers = DriverStatusChange::factory()->online()->count(self::Drivers)->create()->map->user;

        $results = $this->inParallelProcesses(
            $drivers->pluck('id'),
            fn (int $driverId): array => [User::query()->findOrFail($driverId), Trip::query()->findOrFail($trip->id)],
            function (array $loaded): string {
                MatchTrip::make()->handle(...$loaded);

                return self::Won;
            },
        );

        $winners = $results->filter(fn (string $result): bool => $result === self::Won);
        $this->assertCount(1, $winners);
        $this->assertSame(
            array_fill(0, self::Drivers - 1, TripNoLongerAvailableException::class),
            $results->reject(fn (string $result): bool => $result === self::Won)->values()->all(),
        );

        $winnerId = $winners->keys()->sole();
        $trip->refresh();
        $this->assertSame(TripStatus::Matched, $trip->status);
        $this->assertSame($winnerId, $trip->driver_id);
        $this->assertSame([$winnerId], DriverStatusChange::query()->status(DriverStatus::Busy)->pluck('user_id')->all());
        $drivers->reject(fn (User $driver): bool => $driver->id === $winnerId)->each(function (User $loser): void {
            $this->assertSame(DriverStatus::Online, $loser->fresh()->currentStatus()->status);
        });
        $this->assertSame(1, $trip->payments()->where('status', PaymentStatus::Authorized)->count());
        $this->assertSame(self::Drivers - 1, $trip->payments()->where('status', PaymentStatus::Released)->count());
    }

    /**
     * A requested trip whose rider has a default payment method, so the authorization at the match succeeds.
     */
    private function requestedTrip(): Trip
    {
        return Trip::factory()->for($this->riderWithPaymentMethod(), 'rider')->requested()->create();
    }
}
