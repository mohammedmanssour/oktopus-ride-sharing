<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Trips\Actions\CancelTripNoDriverAccepted;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Models\Trip;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CancelTripNoDriverAcceptedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
    }

    #[Test]
    public function a_requested_trip_is_cancelled_with_the_time_and_the_reason(): void
    {
        $trip = Trip::factory()->requested()->create();

        $this->assertTrue(CancelTripNoDriverAccepted::make()->handle($trip));

        $this->assertSame(TripStatus::Cancelled, $trip->status);
        $trip->refresh();
        $this->assertSame(TripStatus::Cancelled, $trip->status);
        $this->assertSame('2027-03-10 10:00:00', $trip->cancelled_at->toDateTimeString());
        $this->assertSame(TripCancellationReason::NoDriverAccepted, $trip->cancellation_reason);
    }

    #[Test]
    #[TestWith(['matched'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function a_trip_in_hand_that_is_not_requested_is_left_as_it_is_with_no_query(string $state): void
    {
        $trip = Trip::factory()->{$state}()->create();
        $before = $trip->fresh()->getAttributes();

        DB::enableQueryLog();
        $cancelled = CancelTripNoDriverAccepted::make()->handle($trip);

        $this->assertFalse($cancelled);
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame($before, $trip->fresh()->getAttributes());
    }

    /**
     * The cancel is a conditional update on the status "requested", so a trip a driver accepted in the
     * meantime stays as it is, even when the model in hand still says requested.
     */
    #[Test]
    #[TestWith([TripStatus::Matched])]
    #[TestWith([TripStatus::EnRoute])]
    #[TestWith([TripStatus::InProgress])]
    #[TestWith([TripStatus::Completed])]
    #[TestWith([TripStatus::Cancelled])]
    public function a_trip_that_is_no_longer_requested_is_left_as_it_is(TripStatus $status): void
    {
        $stale = Trip::factory()->requested()->create();
        Trip::query()->whereKey($stale->id)->update(['status' => $status]);
        $before = $stale->fresh()->getAttributes();

        $this->assertFalse(CancelTripNoDriverAccepted::make()->handle($stale));

        $this->assertSame($before, $stale->fresh()->getAttributes());
    }
}
