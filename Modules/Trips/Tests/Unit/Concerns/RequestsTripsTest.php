<?php

namespace Modules\Trips\Tests\Unit\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RequestsTripsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_rider_with_no_trip_has_no_unpaid_trips(): void
    {
        $this->assertFalse(User::factory()->create()->hasUnpaidTrips());
    }

    #[Test]
    public function a_rider_whose_completed_trips_are_fully_paid_has_no_unpaid_trips(): void
    {
        $rider = User::factory()->create();
        $this->payment($this->completedTrip($rider, 2000), 2000, PaymentStatus::Succeeded);
        $this->payment($this->completedTrip($rider, 1500), 1500, PaymentStatus::Succeeded);

        $this->assertFalse($rider->hasUnpaidTrips());
    }

    #[Test]
    public function a_completed_trip_with_no_payment_is_unpaid(): void
    {
        $rider = User::factory()->create();
        $this->completedTrip($rider, 2000);

        $this->assertTrue($rider->hasUnpaidTrips());
    }

    #[Test]
    #[TestWith([1200, PaymentStatus::Succeeded], 'a part of the final fare')]
    #[TestWith([2000, PaymentStatus::Failed], 'a failed payment')]
    #[TestWith([2000, PaymentStatus::Pending], 'a pending payment')]
    public function a_completed_trip_that_is_not_fully_paid_is_unpaid(int $amount, PaymentStatus $status): void
    {
        $rider = User::factory()->create();
        $this->payment($this->completedTrip($rider, 1500), 1500, PaymentStatus::Succeeded);
        $this->payment($this->completedTrip($rider, 2000), $amount, $status);

        $this->assertTrue($rider->hasUnpaidTrips());
    }

    /**
     * Only a completed trip owes money: an open or cancelled trip has no final fare.
     */
    #[Test]
    public function a_trip_that_is_not_completed_is_not_unpaid(): void
    {
        $rider = User::factory()->create();
        Trip::factory()->cancelled()->create(['rider_id' => $rider->id]);
        Trip::factory()->inProgress()->create(['rider_id' => $rider->id]);

        $this->assertFalse($rider->hasUnpaidTrips());
    }

    #[Test]
    public function another_riders_unpaid_trip_does_not_count(): void
    {
        $this->completedTrip(User::factory()->create(), 2000);

        $this->assertFalse(User::factory()->create()->hasUnpaidTrips());
    }

    private function completedTrip(User $rider, int $finalFare): Trip
    {
        $trip = Trip::factory()->completed()->create(['rider_id' => $rider->id]);
        $trip->update(['final_fare' => Money::fromInt($finalFare, new Currency($trip->currency))]);

        return $trip;
    }

    private function payment(Trip $trip, int $minorUnits, PaymentStatus $status): Payment
    {
        return Payment::factory()->create([
            'trip_id' => $trip->id,
            'amount' => Money::fromInt($minorUnits, new Currency($trip->currency)),
            'status' => $status,
        ]);
    }
}
