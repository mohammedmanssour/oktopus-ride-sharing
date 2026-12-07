<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Actions\CancelTripByDriver;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

class CancelTripByDriverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    public function the_driver_cancels_their_trip_before_pickup_keeps_it_and_goes_back_online(string $state): void
    {
        $trip = Trip::factory()->{$state}()->create();
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        $driver = User::query()->whereKey($trip->driver_id)->firstOrFail();

        $cancelled = CancelTripByDriver::make()->handle($driver, $trip);

        $this->assertModelIs($trip, $cancelled);
        $this->assertSame($driver, $cancelled->driver);
        $trip->refresh();
        $this->assertSame(TripStatus::Cancelled, $trip->status);
        $this->assertSame('2027-03-10 10:00:00', $trip->cancelled_at->toDateTimeString());
        $this->assertSame(TripCancellationReason::DriverCancelled, $trip->cancellation_reason);
        $this->assertSame($driver->id, $trip->driver_id);
        $online = DriverStatusChange::query()->where('previous_id', $busy->id)->sole();
        $this->assertSame(DriverStatus::Online, $online->status);
    }

    /**
     * A requested trip has no driver yet, so no driver is its driver.
     */
    #[Test]
    public function a_driver_gets_not_found_for_a_requested_trip(): void
    {
        $trip = Trip::factory()->requested()->create();

        $this->assertNotFound(User::factory()->create(), $trip);
    }

    #[Test]
    public function another_driver_gets_not_found(): void
    {
        $trip = Trip::factory()->matched()->create();

        $this->assertNotFound(User::factory()->create(), $trip);
    }

    #[Test]
    public function the_rider_of_the_trip_gets_not_found(): void
    {
        $trip = Trip::factory()->matched()->create();

        $this->assertNotFound($trip->rider, $trip);
    }

    #[Test]
    #[TestWith(['inProgress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_after_pickup_or_ended_cannot_be_cancelled_and_the_driver_stays_as_they_are(string $state): void
    {
        $trip = Trip::factory()->{$state}()->create(['driver_id' => User::factory()]);
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        $before = $trip->fresh()->getAttributes();

        $thrown = $this->cancel($trip->driver, $trip);

        $this->assertInstanceOf(TripMoveNotAllowedException::class, $thrown);
        $this->assertSame('This trip cannot move to cancelled now.', $thrown->getMessage());
        $this->assertSame($before, $trip->fresh()->getAttributes());
        $this->assertSame(0, DriverStatusChange::query()->where('previous_id', $busy->id)->count());
    }

    /**
     * The loaded trip still says en route; a parallel pickup moved the row since. The cancel does not try again,
     * and its driver release rolls back.
     */
    #[Test]
    public function a_trip_moved_after_it_was_loaded_is_not_cancelled_and_the_release_rolls_back(): void
    {
        $trip = Trip::factory()->enRoute()->create();
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        Trip::query()->whereKey($trip->id)->update(['status' => TripStatus::InProgress, 'picked_up_at' => '2027-03-10 09:59:00']);

        $this->assertInstanceOf(TripMoveNotAllowedException::class, $this->cancel($trip->driver, $trip));

        $trip->refresh();
        $this->assertSame(TripStatus::InProgress, $trip->status);
        $this->assertNull($trip->cancelled_at);
        $this->assertSame(0, DriverStatusChange::query()->where('previous_id', $busy->id)->count());
    }

    #[Test]
    public function a_failure_of_the_driver_release_leaves_the_trip_as_it_was(): void
    {
        $trip = Trip::factory()->matched()->create();
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        ChangeDriverStatus::shouldRun()->andThrow(new ParallelStatusChangeException);

        $this->assertInstanceOf(ParallelStatusChangeException::class, $this->cancel($trip->driver, $trip));

        $trip->refresh();
        $this->assertSame(TripStatus::Matched, $trip->status);
        $this->assertNull($trip->cancelled_at);
    }

    private function cancel(User $user, Trip $trip): ?Throwable
    {
        try {
            CancelTripByDriver::make()->handle($user, $trip);
        } catch (Throwable $thrown) {
            return $thrown;
        }

        return null;
    }

    private function assertNotFound(User $user, Trip $trip): void
    {
        $before = $trip->fresh()->getAttributes();

        $thrown = $this->cancel($user, $trip);

        $this->assertInstanceOf(ModelNotFoundException::class, $thrown);
        $this->assertSame('No query results for model ['.Trip::class."] {$trip->id}", $thrown->getMessage());
        $this->assertSame($before, $trip->fresh()->getAttributes());
    }
}
