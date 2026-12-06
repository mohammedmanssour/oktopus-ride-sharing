<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Actions\MatchTrip;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripNoLongerAvailableException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Throwable;

/**
 * Real parallel accepts: each driver matches in their own process and database connection, so Postgres decides.
 *
 * The rows must be committed for the other processes to see them, so this class truncates instead of wrapping
 * the test in a transaction. Truncating also removes the rows the migrations seed, such as the roles, so at the
 * end it marks the database as not migrated: the next RefreshDatabase test runs the migrations again.
 */
class MatchTripRaceTest extends TestCase
{
    use DatabaseTruncation;

    private const int Drivers = 50;

    private const string Won = 'won';

    protected function setUp(): void
    {
        parent::setUp();

        $this->beforeApplicationDestroyed(fn () => RefreshDatabaseState::$migrated = false);
    }

    #[Test]
    public function fifty_parallel_accepts_give_one_winner_one_busy_driver_and_fortynine_online_losers(): void
    {
        $trip = Trip::factory()->requested()->create();
        $drivers = DriverStatusChange::factory()->online()->count(self::Drivers)->create()->map->user;

        $results = $this->acceptInParallel($trip, $drivers);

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
    }

    /**
     * Forks one process per driver. Each one connects and loads the trip first, then all of them match at the
     * same moment, so every match passes the check on a requested trip and the conditional update decides.
     *
     * @param  Collection<int, User>  $drivers
     * @return Collection<int, string> the result of each driver by their id: won, or the class of the error
     */
    private function acceptInParallel(Trip $trip, Collection $drivers): Collection
    {
        $startAt = microtime(true) + 2;
        $children = [];

        DB::disconnect();

        foreach ($drivers as $driver) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            $pid = pcntl_fork();

            if (! $pair || $pid === -1) {
                $this->fail('The test could not start a process for each driver.');
            }

            [$parentEnd, $childEnd] = $pair;

            if ($pid === 0) {
                fclose($parentEnd);
                $this->acceptAsAChild($trip->id, $driver->id, $startAt, $childEnd);
            }

            fclose($childEnd);
            $children[$driver->id] = [$pid, $parentEnd];
        }

        return collect($children)->map(function (array $child): string {
            [$pid, $parentEnd] = $child;
            $result = stream_get_contents($parentEnd);
            fclose($parentEnd);
            pcntl_waitpid($pid, $status);

            return $result ?: 'no result';
        });
    }

    /**
     * Runs in the child: matches, writes the result to the parent, and ends with SIGKILL, so the child runs
     * none of the parent's shutdown work (PHPUnit's handlers, the destructors of the copied objects).
     *
     * @param  resource  $toParent
     */
    private function acceptAsAChild(int $tripId, int $driverId, float $startAt, $toParent): never
    {
        try {
            $trip = Trip::query()->findOrFail($tripId);
            $driver = User::query()->findOrFail($driverId);
            time_sleep_until($startAt);

            MatchTrip::make()->handle($driver, $trip);
            $result = self::Won;
        } catch (Throwable $exception) {
            $result = $exception::class;
        }

        fwrite($toParent, $result);
        fclose($toParent);
        posix_kill(posix_getpid(), SIGKILL);

        exit(1);
    }
}
