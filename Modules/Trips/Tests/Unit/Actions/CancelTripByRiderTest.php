<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Actions\CancelTripByRider;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

class CancelTripByRiderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function the_rider_cancels_a_requested_trip_and_no_driver_is_released(): void
    {
        $trip = Trip::factory()->requested()->create();

        $cancelled = CancelTripByRider::make()->handle($trip->rider, $trip);

        $this->assertModelIs($trip, $cancelled);
        $this->assertSame(TripStatus::Cancelled, $cancelled->status);
        $this->assertCancelledBy($trip, TripCancellationReason::RiderCancelled);
        $this->assertSame(0, DriverStatusChange::query()->count());
    }

    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['enRoute'])]
    public function the_rider_cancels_an_accepted_trip_before_pickup_and_the_driver_goes_back_online(string $state): void
    {
        $trip = Trip::factory()->{$state}()->create();
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        CancelTripByRider::make()->handle($trip->rider, $trip);

        $this->assertCancelledBy($trip, TripCancellationReason::RiderCancelled);
        $this->assertSame($trip->driver_id, $trip->fresh()->driver_id);
        $online = DriverStatusChange::query()->where('previous_id', $busy->id)->sole();
        $this->assertSame(DriverStatus::Online, $online->status);
    }

    #[Test]
    public function another_user_gets_not_found(): void
    {
        $trip = Trip::factory()->requested()->create();

        $thrown = $this->cancel(User::factory()->create(), $trip);

        $this->assertInstanceOf(ModelNotFoundException::class, $thrown);
        $this->assertSame('No query results for model ['.Trip::class."] {$trip->id}", $thrown->getMessage());
        $this->assertSame(TripStatus::Requested, $trip->fresh()->status);
    }

    #[Test]
    public function the_driver_of_the_trip_gets_not_found(): void
    {
        $trip = Trip::factory()->matched()->create();

        $this->assertInstanceOf(ModelNotFoundException::class, $this->cancel($trip->driver, $trip));

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
    }

    #[Test]
    #[TestWith(['inProgress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_after_pickup_or_ended_cannot_be_cancelled(string $state): void
    {
        $trip = Trip::factory()->{$state}()->create();
        $before = $trip->fresh()->getAttributes();

        $thrown = $this->cancel($trip->rider, $trip);

        $this->assertInstanceOf(TripMoveNotAllowedException::class, $thrown);
        $this->assertSame('This trip cannot move to cancelled now.', $thrown->getMessage());
        $this->assertSame($before, $trip->fresh()->getAttributes());
    }

    /**
     * The loaded trip still says matched; a parallel departure moved the row since. The cancel does not try
     * again, and its driver release rolls back.
     */
    #[Test]
    public function a_trip_moved_after_it_was_loaded_is_not_cancelled_and_the_release_rolls_back(): void
    {
        $trip = Trip::factory()->matched()->create();
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        Trip::query()->whereKey($trip->id)->update(['status' => TripStatus::EnRoute, 'departed_at' => '2027-03-10 09:59:00']);

        $this->assertInstanceOf(TripMoveNotAllowedException::class, $this->cancel($trip->rider, $trip));

        $this->assertSame(TripStatus::EnRoute, $trip->fresh()->status);
        $this->assertNull($trip->fresh()->cancelled_at);
        $this->assertSame(0, DriverStatusChange::query()->where('previous_id', $busy->id)->count());
    }

    #[Test]
    public function a_failure_of_the_driver_release_leaves_the_trip_as_it_was(): void
    {
        $trip = Trip::factory()->matched()->create();
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        ChangeDriverStatus::shouldRun()->andThrow(new ParallelStatusChangeException);

        $this->assertInstanceOf(ParallelStatusChangeException::class, $this->cancel($trip->rider, $trip));

        $this->assertSame(TripStatus::Matched, $trip->fresh()->status);
        $this->assertNull($trip->fresh()->cancelled_at);
    }

    private function cancel(User $user, Trip $trip): ?Throwable
    {
        try {
            CancelTripByRider::make()->handle($user, $trip);
        } catch (Throwable $thrown) {
            return $thrown;
        }

        return null;
    }

    private function assertCancelledBy(Trip $trip, TripCancellationReason $reason): void
    {
        $trip->refresh();
        $this->assertSame(TripStatus::Cancelled, $trip->status);
        $this->assertSame('2027-03-10 10:00:00', $trip->cancelled_at->toDateTimeString());
        $this->assertSame($reason, $trip->cancellation_reason);
    }
}
