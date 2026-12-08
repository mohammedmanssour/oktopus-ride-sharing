<?php

namespace Modules\Billing\Tests\Unit\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class HasPaymentsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<int>  $succeededAmounts
     */
    #[Test]
    #[TestWith([[], false, false], 'no payment')]
    #[TestWith([[1200], false, true], 'one payment below the final fare')]
    #[TestWith([[2000], true, false], 'one payment equal to the final fare')]
    #[TestWith([[1500, 500], true, false], 'two payments that add up to the final fare')]
    #[TestWith([[1500, 300], false, true], 'two payments below the final fare')]
    public function a_completed_trip_compares_its_succeeded_payments_with_its_final_fare(array $succeededAmounts, bool $isFullyPaid, bool $isPartiallyPaid): void
    {
        $trip = $this->completedTripWithFinalFare(2000);

        foreach ($succeededAmounts as $amount) {
            $this->payment($trip, $amount, PaymentStatus::Succeeded);
        }

        $this->assertSame($isFullyPaid, $trip->is_fully_paid);
        $this->assertSame($isPartiallyPaid, $trip->is_partially_paid);
    }

    #[Test]
    #[TestWith([PaymentStatus::Pending])]
    #[TestWith([PaymentStatus::Authorized])]
    #[TestWith([PaymentStatus::Released])]
    #[TestWith([PaymentStatus::Failed])]
    public function a_payment_that_did_not_succeed_pays_nothing(PaymentStatus $status): void
    {
        $trip = $this->completedTripWithFinalFare(2000);

        $this->payment($trip, 2000, $status);

        $this->assertFalse($trip->is_fully_paid);
        $this->assertFalse($trip->is_partially_paid);
    }

    #[Test]
    public function the_paid_amount_is_the_sum_of_the_succeeded_payments(): void
    {
        $trip = $this->completedTripWithFinalFare(2000);
        $this->payment($trip, 1500, PaymentStatus::Succeeded);
        $this->payment($trip, 300, PaymentStatus::Succeeded);
        $this->payment($trip, 900, PaymentStatus::Failed);

        $this->assertTrue($trip->getPaidAmount()->equals(Money::fromInt(1800, new Currency($trip->currency))));
    }

    #[Test]
    public function the_paid_amount_is_zero_in_the_currency_of_the_trip_for_no_succeeded_payment(): void
    {
        $trip = $this->completedTripWithFinalFare(2000);

        $this->assertTrue($trip->getPaidAmount()->equals(Money::zero(new Currency($trip->currency))));
    }

    #[Test]
    public function a_trip_without_a_final_fare_is_not_paid(): void
    {
        $trip = Trip::factory()->matched()->create();

        $this->payment($trip, 2000, PaymentStatus::Authorized);

        $this->assertFalse($trip->is_fully_paid);
        $this->assertFalse($trip->is_partially_paid);
    }

    /**
     * The scope gives the same answer as `is_fully_paid` for a trip with a final fare.
     *
     * @param  list<int>  $succeededAmounts
     */
    #[Test]
    #[TestWith([[], true], 'no payment')]
    #[TestWith([[1200], true], 'one payment below the final fare')]
    #[TestWith([[2000], false], 'one payment equal to the final fare')]
    #[TestWith([[1500, 500], false], 'two payments that add up to the final fare')]
    #[TestWith([[1500, 300], true], 'two payments below the final fare')]
    public function the_scope_finds_a_trip_whose_succeeded_payments_do_not_cover_its_final_fare(array $succeededAmounts, bool $isFound): void
    {
        $trip = $this->completedTripWithFinalFare(2000);
        $this->payment($this->completedTripWithFinalFare(9000), 9000, PaymentStatus::Succeeded);

        foreach ($succeededAmounts as $amount) {
            $this->payment($trip, $amount, PaymentStatus::Succeeded);
        }

        $this->assertSame($isFound ? [$trip->id] : [], Trip::query()->whereNotFullyPaid()->get()->modelKeys());
    }

    #[Test]
    #[TestWith([PaymentStatus::Pending])]
    #[TestWith([PaymentStatus::Authorized])]
    #[TestWith([PaymentStatus::Released])]
    #[TestWith([PaymentStatus::Failed])]
    public function the_scope_counts_only_succeeded_payments(PaymentStatus $status): void
    {
        $trip = $this->completedTripWithFinalFare(2000);
        $this->payment($trip, 2000, $status);

        $this->assertSame([$trip->id], Trip::query()->whereNotFullyPaid()->get()->modelKeys());
    }

    #[Test]
    public function the_scope_leaves_out_a_trip_without_a_final_fare(): void
    {
        Trip::factory()->matched()->create();
        Trip::factory()->cancelled()->create();

        $this->assertSame(0, Trip::query()->whereNotFullyPaid()->count());
    }

    private function completedTripWithFinalFare(int $minorUnits): Trip
    {
        $trip = Trip::factory()->completed()->create();
        $trip->update(['final_fare' => Money::fromInt($minorUnits, new Currency($trip->currency))]);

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
