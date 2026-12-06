<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Trips\Actions\DepartTrip;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DepartTripTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function the_driver_of_a_matched_trip_departs_and_the_trip_is_en_route(): void
    {
        $trip = Trip::factory()->matched()->create();
        $driver = User::query()->findOrFail($trip->driver_id);

        $departed = DepartTrip::make()->handle($driver, $trip);

        $this->assertModelIs($trip, $departed);
        $this->assertSame($driver, $departed->driver);
        $this->assertSame(TripStatus::EnRoute, $departed->status);
        $trip->refresh();
        $this->assertSame(TripStatus::EnRoute, $trip->status);
        $this->assertSame('2027-03-10 10:00:00', $trip->departed_at->toDateTimeString());
    }

    #[Test]
    public function the_loaded_trip_has_the_same_updated_at_as_the_row_after_the_move(): void
    {
        $trip = Trip::factory()->matched()->create();
        Carbon::setTestNow('2027-03-10 10:05:00');

        $departed = DepartTrip::make()->handle(User::query()->findOrFail($trip->driver_id), $trip);

        $this->assertSame('2027-03-10 10:05:00', $departed->updated_at->toDateTimeString());
        $this->assertSame('2027-03-10 10:05:00', $trip->fresh()->updated_at->toDateTimeString());
    }

    /**
     * The same error as a missing trip, so the answer does not tell whether the trip exists.
     */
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
    public function the_driver_is_checked_before_the_move(): void
    {
        $trip = Trip::factory()->completed()->create();

        $this->assertNotFound(User::factory()->create(), $trip);
    }

    #[Test]
    public function a_trip_that_is_not_matched_cannot_depart(): void
    {
        $trip = Trip::factory()->inProgress()->create();
        $before = $trip->fresh()->getAttributes();

        try {
            DepartTrip::make()->handle($trip->driver, $trip);
            $this->fail('A trip in progress departed.');
        } catch (TripMoveNotAllowedException $exception) {
            $this->assertSame('This trip cannot move to en route now.', $exception->getMessage());
        }

        $this->assertSame($before, $trip->fresh()->getAttributes());
    }

    /**
     * The loaded trip still says matched; a parallel departure moved the row since.
     */
    #[Test]
    public function a_trip_that_departed_after_it_was_loaded_cannot_depart_again(): void
    {
        $trip = Trip::factory()->matched()->create();
        Trip::query()->whereKey($trip->id)->update(['status' => TripStatus::EnRoute, 'departed_at' => '2027-03-10 09:59:00']);

        $this->expectException(TripMoveNotAllowedException::class);

        try {
            DepartTrip::make()->handle($trip->driver, $trip);
        } finally {
            $this->assertSame('2027-03-10 09:59:00', $trip->fresh()->departed_at->toDateTimeString());
        }
    }

    private function assertNotFound(User $user, Trip $trip): void
    {
        $before = $trip->fresh()->getAttributes();

        try {
            DepartTrip::make()->handle($user, $trip);
            $this->fail('A user who is not the driver moved the trip.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame('No query results for model ['.Trip::class."] {$trip->id}", $exception->getMessage());
        }

        $this->assertSame($before, $trip->fresh()->getAttributes());
    }
}
