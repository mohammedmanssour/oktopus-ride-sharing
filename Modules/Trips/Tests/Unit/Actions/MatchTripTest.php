<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Actions\MatchTrip;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\OpenTripAsRiderException;
use Modules\Trips\Exceptions\OwnTripException;
use Modules\Trips\Exceptions\TripNoLongerAvailableException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

class MatchTripTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function an_online_driver_matches_a_requested_trip_and_becomes_busy(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $driver = $online->user;
        $trip = Trip::factory()->requested()->create();

        $matched = MatchTrip::make()->handle($driver, $trip);

        $this->assertModelIs($trip, $matched);
        $this->assertTrue($matched->relationLoaded('driver'));
        $this->assertSame($driver, $matched->driver);
        $trip->refresh();
        $this->assertSame(TripStatus::Matched, $trip->status);
        $this->assertSame($driver->id, $trip->driver_id);
        $this->assertSame('2027-03-10 10:00:00', $trip->matched_at->toDateTimeString());
        $busy = DriverStatusChange::query()->where('previous_id', $online->id)->sole();
        $this->assertSame(DriverStatus::Busy, $busy->status);
        $this->assertSame(2, $driver->driverStatusChanges()->count());
        $this->assertSame(DriverStatus::Busy, $driver->currentStatus()->status);
    }

    /**
     * The same error as a missing trip, so the answer does not tell whether the trip exists.
     */
    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_that_is_not_requested_is_not_found(string $state): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $trip = Trip::factory()->{$state}()->create();
        $before = $trip->fresh()->getAttributes();

        try {
            MatchTrip::make()->handle($online->user, $trip);
            $this->fail('A trip that is not requested was matched.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame('No query results for model ['.Trip::class."] {$trip->id}", $exception->getMessage());
        }

        $this->assertSame($before, $trip->fresh()->getAttributes());
        $this->assertSame(1, $online->user->driverStatusChanges()->count());
    }

    #[Test]
    public function the_trip_status_is_checked_before_the_rider(): void
    {
        $driver = User::factory()->create();
        $trip = Trip::factory()->for($driver, 'rider')->completed()->create();

        $this->expectException(ModelNotFoundException::class);

        MatchTrip::make()->handle($driver, $trip);
    }

    #[Test]
    public function the_rider_of_the_trip_is_refused(): void
    {
        $driver = $this->onlineDriver();
        $trip = Trip::factory()->for($driver, 'rider')->requested()->create();

        $this->assertRefused(OwnTripException::class, $driver, $trip, statusRows: 1);
    }

    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    #[TestWith(['inProgress'])]
    public function a_driver_with_an_open_trip_as_a_rider_is_refused(string $state): void
    {
        $driver = $this->onlineDriver();
        Trip::factory()->for($driver, 'rider')->{$state}()->create();

        $this->assertRefused(OpenTripAsRiderException::class, $driver, Trip::factory()->requested()->create(), statusRows: 1);
    }

    #[Test]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_driver_with_a_closed_trip_as_a_rider_matches(string $state): void
    {
        $driver = $this->onlineDriver();
        Trip::factory()->for($driver, 'rider')->{$state}()->create();

        $trip = MatchTrip::make()->handle($driver, Trip::factory()->requested()->create());

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }

    #[Test]
    public function a_driver_with_no_status_history_is_refused_as_offline(): void
    {
        $this->assertRefused(DriverOfflineException::class, User::factory()->create(), Trip::factory()->requested()->create(), statusRows: 0);
    }

    #[Test]
    public function an_offline_driver_is_refused(): void
    {
        $offline = DriverStatusChange::factory()->offline()->after(DriverStatusChange::factory()->online()->create())->create();

        $this->assertRefused(DriverOfflineException::class, $offline->user, Trip::factory()->requested()->create(), statusRows: 2);
    }

    #[Test]
    public function a_busy_driver_is_refused(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();

        $this->assertRefused(DriverBusyException::class, $busy->user, Trip::factory()->requested()->create(), statusRows: 1);
    }

    /**
     * The driver's own requested trip is also an open trip as a rider, and the driver is offline.
     */
    #[Test]
    public function the_rider_is_checked_before_the_open_trip_and_the_driver_status(): void
    {
        $driver = User::factory()->create();
        $trip = Trip::factory()->for($driver, 'rider')->requested()->create();

        $this->assertRefused(OwnTripException::class, $driver, $trip, statusRows: 0);
    }

    #[Test]
    public function the_open_trip_is_checked_before_the_driver_status(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();
        Trip::factory()->for($busy->user, 'rider')->requested()->create();

        $this->assertRefused(OpenTripAsRiderException::class, $busy->user, Trip::factory()->requested()->create(), statusRows: 1);
    }

    #[Test]
    public function a_failure_of_the_busy_mark_leaves_the_trip_requested_with_no_driver(): void
    {
        $driver = $this->onlineDriver();
        $trip = Trip::factory()->requested()->create();
        ChangeDriverStatus::shouldRun()->andThrow(new ParallelStatusChangeException);

        $this->assertRefused(ParallelStatusChangeException::class, $driver, $trip, statusRows: 1);
    }

    /**
     * The loaded trip still says requested, as the pre-check read it; another driver matched the row since.
     */
    #[Test]
    public function a_trip_another_driver_matched_after_the_check_is_no_longer_available(): void
    {
        $driver = $this->onlineDriver();
        $trip = Trip::factory()->requested()->create();
        $winner = User::factory()->create();
        Trip::query()->whereKey($trip->id)->update([
            'status' => TripStatus::Matched,
            'driver_id' => $winner->id,
            'matched_at' => now(),
        ]);

        $this->assertRefusedAsLoser($driver, $trip);

        $trip->refresh();
        $this->assertSame(TripStatus::Matched, $trip->status);
        $this->assertSame($winner->id, $trip->driver_id);
    }

    #[Test]
    public function a_trip_cancelled_after_the_check_is_no_longer_available_and_stays_cancelled(): void
    {
        $driver = $this->onlineDriver();
        $trip = Trip::factory()->requested()->create();
        Trip::query()->whereKey($trip->id)->update([
            'status' => TripStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => TripCancellationReason::NoDriverAccepted,
        ]);

        $this->assertRefusedAsLoser($driver, $trip);

        $trip->refresh();
        $this->assertSame(TripStatus::Cancelled, $trip->status);
        $this->assertNull($trip->driver_id);
        $this->assertNull($trip->matched_at);
    }

    /**
     * The driver accepts another trip at the same moment: that match marks the driver busy after this match
     * read the driver's status, so this busy mark hits the unique index on previous_id (ADR 0007).
     */
    #[Test]
    public function a_driver_who_accepts_two_trips_at_once_gets_a_parallel_change_conflict_and_the_second_trip_stays_requested(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $trip = Trip::factory()->requested()->create();
        $this->markBusyByAnotherMatchAfterTheRead($online);

        $this->assertRefused(ParallelStatusChangeException::class, $online->user, $trip, statusRows: 2);
        $this->assertSame(DriverStatus::Busy, DriverStatusChange::query()->where('previous_id', $online->id)->sole()->status);
    }

    private function onlineDriver(): User
    {
        return DriverStatusChange::factory()->online()->create()->user;
    }

    /**
     * Makes the read miss the other match: when this match inserts its busy row, after it read the newest row,
     * the other match's busy row, replacing the same row, is inserted first.
     *
     * Then it opens a savepoint, because a failed statement aborts the Postgres transaction. The match rolls
     * back to that savepoint, so the other match's row stays and the test can query again.
     */
    private function markBusyByAnotherMatchAfterTheRead(DriverStatusChange $newest): void
    {
        $inserted = false;

        DriverStatusChange::creating(function () use ($newest, &$inserted): void {
            if ($inserted) {
                return;
            }

            $inserted = true;
            DB::table('driver_status_changes')->insert([
                'user_id' => $newest->user_id,
                'previous_id' => $newest->id,
                'status' => DriverStatus::Busy->value,
                'created_at' => now(),
            ]);
            DB::beginTransaction();
        });
    }

    /**
     * The match gives the loser's error, and the driver stays online with no new status row.
     */
    private function assertRefusedAsLoser(User $driver, Trip $trip): void
    {
        $thrown = null;

        try {
            MatchTrip::make()->handle($driver, $trip);
        } catch (Throwable $caught) {
            $thrown = $caught;
        }

        $this->assertInstanceOf(TripNoLongerAvailableException::class, $thrown);
        $this->assertSame(1, $driver->driverStatusChanges()->count());
        $this->assertSame(DriverStatus::Online, $driver->fresh()->currentStatus()->status);
    }

    /**
     * The match throws the given error and changes nothing: the trip is requested with no driver,
     * and the driver keeps their status rows.
     *
     * @param  class-string<Throwable>  $exception
     */
    private function assertRefused(string $exception, User $driver, Trip $trip, int $statusRows): void
    {
        $thrown = null;

        try {
            MatchTrip::make()->handle($driver, $trip);
        } catch (Throwable $caught) {
            $thrown = $caught;
        }

        $this->assertInstanceOf($exception, $thrown);
        $trip->refresh();
        $this->assertSame(TripStatus::Requested, $trip->status);
        $this->assertNull($trip->driver_id);
        $this->assertNull($trip->matched_at);
        $this->assertSame($statusRows, $driver->driverStatusChanges()->count());
    }
}
