<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Actions\PayUnpaidTrip;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\TripPaidException;
use Modules\Billing\Exceptions\TripPaymentRefusedException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PayUnpaidTripTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
        FakesPaymentProvider,
        RefreshDatabase;

    private FakePayments $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = $this->fakePaymentProvider()->payments();
    }

    #[Test]
    public function it_takes_what_the_trip_owes_from_the_chosen_payment_method(): void
    {
        $trip = $this->unpaidTrip(2000);
        $chosen = PaymentMethod::factory()->for($trip->rider->billingProfile)->create();

        $paidTrip = PayUnpaidTrip::make()->handle($trip->rider, $trip, $chosen);

        $payment = Payment::query()->where('status', PaymentStatus::Succeeded)->sole();
        $this->assertTrue($paidTrip->is($trip));
        $this->assertTrue($paidTrip->is_fully_paid);
        $this->assertSame($chosen->id, $payment->payment_method_id);
        $this->assertTrue($payment->amount->equals($trip->final_fare));
        $this->assertSame([['payment' => $payment->id, 'amount' => '2000', 'currency' => $trip->currency]], $this->provider->paid());
    }

    #[Test]
    public function it_takes_only_the_part_that_is_not_paid(): void
    {
        $trip = $this->unpaidTrip(2000);
        Payment::factory()->for($trip)->succeeded()->create(['amount' => Money::fromInt(1500, new Currency($trip->currency))]);

        PayUnpaidTrip::make()->handle($trip->rider, $trip, $this->defaultPaymentMethod($trip));

        $this->assertSame('500', $this->provider->paid()[0]['amount']);
        $this->assertTrue($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function a_user_who_is_not_the_rider_gets_not_found_and_pays_nothing(): void
    {
        $trip = $this->unpaidTrip(2000);
        $other = $this->riderWithPaymentMethod();

        try {
            PayUnpaidTrip::make()->handle($other, $trip, $other->billingProfile->defaultPaymentMethod);
            $this->fail('The action did not throw.');
        } catch (ModelNotFoundException) {
            $this->assertSame(0, $this->provider->callCount());
        }
    }

    #[Test]
    public function a_fully_paid_trip_throws_and_gets_no_payment(): void
    {
        $trip = $this->unpaidTrip(2000);
        Payment::factory()->for($trip)->succeeded()->create(['amount' => Money::fromInt(2000, new Currency($trip->currency))]);

        try {
            PayUnpaidTrip::make()->handle($trip->rider, $trip, $this->defaultPaymentMethod($trip));
            $this->fail('The action did not throw.');
        } catch (TripPaidException) {
            $this->assertSame(2, Payment::query()->count());
            $this->assertSame(0, $this->provider->callCount());
        }
    }

    #[Test]
    public function a_trip_that_is_not_completed_throws(): void
    {
        $rider = $this->riderWithPaymentMethod();
        $trip = Trip::factory()->inProgress()->create(['rider_id' => $rider->id]);

        $this->expectException(TripPaidException::class);

        PayUnpaidTrip::make()->handle($rider, $trip, $rider->billingProfile->defaultPaymentMethod);
    }

    #[Test]
    public function a_refused_payment_method_throws_and_the_payment_is_failed(): void
    {
        $trip = $this->unpaidTrip(2000);
        $this->provider->declines();

        try {
            PayUnpaidTrip::make()->handle($trip->rider, $trip, $this->defaultPaymentMethod($trip));
            $this->fail('The action did not throw.');
        } catch (TripPaymentRefusedException) {
            $this->assertSame(PaymentStatus::Failed, Payment::query()->latest('id')->first()->status);
            $this->assertFalse($trip->fresh()->is_fully_paid);
        }
    }

    #[Test]
    public function a_payment_with_no_answer_throws_and_a_second_try_moves_the_money_once(): void
    {
        $trip = $this->unpaidTrip(2000);
        $paymentMethod = $this->defaultPaymentMethod($trip);
        $this->provider->timesOut();

        try {
            PayUnpaidTrip::make()->handle($trip->rider, $trip, $paymentMethod);
            $this->fail('The action did not throw.');
        } catch (PaymentProviderUnavailableException) {
            $this->assertSame(PaymentStatus::Pending, Payment::query()->latest('id')->first()->status);
        }

        PayUnpaidTrip::make()->handle($trip->rider, $trip->fresh(), $paymentMethod);

        $this->assertSame(2, Payment::query()->count());
        $this->assertCount(1, $this->provider->paid());
        $this->assertTrue($trip->fresh()->is_fully_paid);
    }

    /**
     * A completed trip with a failed payment of its final fare.
     */
    private function unpaidTrip(int $finalFare): Trip
    {
        $trip = Trip::factory()->completed()->create(['rider_id' => $this->riderWithPaymentMethod()->id]);
        $trip->update(['final_fare' => Money::fromInt($finalFare, new Currency($trip->currency))]);
        Payment::factory()->for($trip)->failed()->create(['amount' => $trip->final_fare]);

        return $trip;
    }

    private function defaultPaymentMethod(Trip $trip): PaymentMethod
    {
        return $trip->rider->billingProfile->defaultPaymentMethod;
    }
}
