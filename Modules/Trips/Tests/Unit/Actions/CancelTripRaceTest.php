<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Actions\CancelTripByRider;
use Modules\Trips\Actions\PickUpTrip;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Support\RunsInParallelProcesses;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The rider cancels at the moment the driver picks them up: each call runs in its own process and database
 * connection, so Postgres decides.
 */
class CancelTripRaceTest extends TestCase
{
    use DatabaseTruncation,
        RunsInParallelProcesses;

    private const string Won = 'won';

    private const string Cancel = 'cancel';

    private const string Pickup = 'pickup';

    #[Test]
    public function a_parallel_cancel_and_pickup_give_one_result_not_both(): void
    {
        $trip = Trip::factory()->enRoute()->create();
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        $results = $this->inParallelProcesses(
            [self::Cancel, self::Pickup],
            fn (string $move): array => [
                $move,
                User::query()->findOrFail($move === self::Cancel ? $trip->rider_id : $trip->driver_id),
                Trip::query()->findOrFail($trip->id),
            ],
            function (array $loaded): string {
                [$move, $user, $loadedTrip] = $loaded;

                $move === self::Cancel
                    ? CancelTripByRider::make()->handle($user, $loadedTrip)
                    : PickUpTrip::make()->handle($user, $loadedTrip);

                return self::Won;
            },
        );

        $winner = $results->filter(fn (string $result): bool => $result === self::Won)->keys()->sole();
        $this->assertSame(TripMoveNotAllowedException::class, $results->reject(fn (string $result): bool => $result === self::Won)->sole());

        $trip->refresh();
        $released = DriverStatusChange::query()->where('previous_id', $busy->id)->get();

        if ($winner === self::Cancel) {
            $this->assertSame(TripStatus::Cancelled, $trip->status);
            $this->assertNull($trip->picked_up_at);
            $this->assertSame([DriverStatus::Online], $released->pluck('status')->all());
        } else {
            $this->assertSame(TripStatus::InProgress, $trip->status);
            $this->assertNull($trip->cancelled_at);
            $this->assertSame([], $released->all());
        }
    }
}
