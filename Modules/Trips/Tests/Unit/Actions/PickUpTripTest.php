<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Trips\Actions\PickUpTrip;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PickUpTripTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function the_driver_of_an_en_route_trip_picks_up_the_rider_and_the_trip_is_in_progress(): void
    {
        $trip = Trip::factory()->enRoute()->create();
        $driver = User::query()->findOrFail($trip->driver_id);

        $pickedUp = PickUpTrip::make()->handle($driver, $trip);

        $this->assertModelIs($trip, $pickedUp);
        $this->assertSame($driver, $pickedUp->driver);
        $this->assertSame(TripStatus::InProgress, $pickedUp->status);
        $trip->refresh();
        $this->assertSame(TripStatus::InProgress, $trip->status);
        $this->assertSame('2027-03-10 10:00:00', $trip->picked_up_at->toDateTimeString());
    }

    /**
     * The same error as a missing trip, so the answer does not tell whether the trip exists.
     */
    #[Test]
    public function another_driver_gets_not_found(): void
    {
        $trip = Trip::factory()->enRoute()->create();

        $this->assertNotFound(User::factory()->create(), $trip);
    }

    #[Test]
    public function the_rider_of_the_trip_gets_not_found(): void
    {
        $trip = Trip::factory()->enRoute()->create();

        $this->assertNotFound($trip->rider, $trip);
    }

    #[Test]
    public function the_driver_is_checked_before_the_move(): void
    {
        $trip = Trip::factory()->completed()->create();

        $this->assertNotFound(User::factory()->create(), $trip);
    }

    #[Test]
    public function a_trip_that_is_not_en_route_cannot_pick_up(): void
    {
        $trip = Trip::factory()->matched()->create();
        $before = $trip->fresh()->getAttributes();

        try {
            PickUpTrip::make()->handle($trip->driver, $trip);
            $this->fail('A matched trip skipped the departure.');
        } catch (TripMoveNotAllowedException $exception) {
            $this->assertSame('This trip cannot move to in progress now.', $exception->getMessage());
        }

        $this->assertSame($before, $trip->fresh()->getAttributes());
    }

    /**
     * The loaded trip still says en route; a parallel pickup moved the row since.
     */
    #[Test]
    public function a_trip_picked_up_after_it_was_loaded_cannot_be_picked_up_again(): void
    {
        $trip = Trip::factory()->enRoute()->create();
        Trip::query()->whereKey($trip->id)->update(['status' => TripStatus::InProgress, 'picked_up_at' => '2027-03-10 09:59:00']);

        $this->expectException(TripMoveNotAllowedException::class);

        try {
            PickUpTrip::make()->handle($trip->driver, $trip);
        } finally {
            $this->assertSame('2027-03-10 09:59:00', $trip->fresh()->picked_up_at->toDateTimeString());
        }
    }

    private function assertNotFound(User $user, Trip $trip): void
    {
        $before = $trip->fresh()->getAttributes();

        try {
            PickUpTrip::make()->handle($user, $trip);
            $this->fail('A user who is not the driver moved the trip.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame('No query results for model ['.Trip::class."] {$trip->id}", $exception->getMessage());
        }

        $this->assertSame($before, $trip->fresh()->getAttributes());
    }
}
