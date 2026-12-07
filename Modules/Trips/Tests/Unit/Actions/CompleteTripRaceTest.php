<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Modules\Billing\Models\LedgerEntry;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Actions\CompleteTrip;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Support\RunsInParallelProcesses;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Real parallel completions, such as a double tap: each call runs in its own process and database connection,
 * so Postgres decides.
 */
class CompleteTripRaceTest extends TestCase
{
    use DatabaseTruncation,
        RunsInParallelProcesses;

    private const string Won = 'won';

    #[Test]
    public function two_parallel_completions_complete_the_trip_once_release_the_driver_once_and_leave_one_payment(): void
    {
        $trip = Trip::factory()->inProgress()->create();
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        $results = $this->inParallelProcesses(
            [1, 2],
            fn (): array => [User::query()->findOrFail($trip->driver_id), Trip::query()->findOrFail($trip->id)],
            function (array $loaded): string {
                CompleteTrip::make()->handle(...$loaded);

                return self::Won;
            },
        );

        $this->assertSame([self::Won], $results->filter(fn (string $result): bool => $result === self::Won)->values()->all());
        $this->assertContains(
            $results->reject(fn (string $result): bool => $result === self::Won)->sole(),
            [TripMoveNotAllowedException::class, ParallelStatusChangeException::class],
        );

        $trip->refresh();
        $this->assertSame(TripStatus::Completed, $trip->status);
        $this->assertNotNull($trip->final_fare);
        $online = DriverStatusChange::query()->where('previous_id', $busy->id)->sole();
        $this->assertSame(DriverStatus::Online, $online->status);
        $this->assertSame(2, DriverStatusChange::query()->where('user_id', $trip->driver_id)->count());
        $this->assertSame($trip->id, LedgerEntry::query()->sole()->trip_id);
    }
}
