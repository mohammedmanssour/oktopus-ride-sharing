<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Actions\ChargeTrip;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\TripOwesNothingException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ChargeTripTest extends TestCase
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
    public function it_takes_the_final_fare_from_the_riders_default_payment_method(): void
    {
        $trip = $this->completedTrip(2000);
        $billingProfile = $trip->rider->billingProfile;

        $payment = ChargeTrip::make()->handle($trip)->sole();

        $this->assertModelIs($payment, Payment::query()->sole());
        $this->assertSame($trip->id, $payment->trip_id);
        $this->assertSame($billingProfile->id, $payment->billing_profile_id);
        $this->assertSame($billingProfile->default_payment_method_id, $payment->payment_method_id);
        $this->assertTrue($payment->amount->equals($trip->final_fare));
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertStringStartsWith('pi_fake_', $payment->provider_reference_id);
        $this->assertSame([['payment' => $payment->id, 'amount' => '2000', 'currency' => $trip->currency]], $this->provider->paid());
        $this->assertTrue($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function a_refused_payment_is_failed_and_the_trip_stays_unpaid(): void
    {
        $trip = $this->completedTrip(2000);
        $this->provider->declines('insufficient_funds');

        $payment = ChargeTrip::make()->handle($trip)->sole();

        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertStringStartsWith('pi_fake_', $payment->provider_reference_id);
        $this->assertFalse($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function a_payment_with_no_answer_stays_pending_and_throws_nothing(): void
    {
        $trip = $this->completedTrip(2000);
        $this->provider->timesOut();

        $payment = ChargeTrip::make()->handle($trip)->sole();

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->provider_reference_id);
    }

    #[Test]
    public function a_retry_of_a_pending_payment_uses_the_same_payment_and_moves_the_money_once(): void
    {
        $trip = $this->completedTrip(2000);
        $this->provider->timesOut();
        $pending = ChargeTrip::make()->handle($trip)->sole();

        $retried = ChargeTrip::make()->handle($trip->fresh())->sole();

        $this->assertModelIs($pending, $retried);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(PaymentStatus::Succeeded, $retried->status);
        $this->assertCount(1, $this->provider->paid());
        $this->assertSame(2, $this->provider->callCount());
    }

    #[Test]
    public function a_trip_after_a_failed_payment_gets_a_new_payment(): void
    {
        $trip = $this->completedTrip(2000);
        $this->provider->declines();
        $failed = ChargeTrip::make()->handle($trip)->sole();

        $second = ChargeTrip::make()->handle($trip->fresh())->sole();

        $this->assertModelIsNot($failed, $second);
        $this->assertSame(PaymentStatus::Failed, $failed->fresh()->status);
        $this->assertSame(PaymentStatus::Succeeded, $second->status);
        $this->assertTrue($second->amount->equals($trip->final_fare));
    }

    #[Test]
    public function it_takes_only_what_the_trip_still_owes(): void
    {
        $trip = $this->completedTrip(2000);
        Payment::factory()->succeeded()->create([
            'trip_id' => $trip->id,
            'amount' => Money::fromInt(1500, new Currency($trip->currency)),
        ]);

        $payment = ChargeTrip::make()->handle($trip)->sole();

        $this->assertTrue($payment->amount->equals(Money::fromInt(500, new Currency($trip->currency))));
        $this->assertTrue($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function a_fully_paid_trip_throws_and_gets_no_payment(): void
    {
        $trip = $this->completedTrip(2000);
        ChargeTrip::make()->handle($trip);

        try {
            ChargeTrip::make()->handle($trip->fresh());
            $this->fail('A fully paid trip was charged.');
        } catch (TripOwesNothingException) {
            $this->assertSame(1, Payment::query()->count());
            $this->assertSame(1, $this->provider->callCount());
        }
    }

    #[Test]
    public function a_trip_with_no_final_fare_throws(): void
    {
        $trip = Trip::factory()->inProgress()->create(['rider_id' => $this->riderWithPaymentMethod()]);

        $this->expectException(TripOwesNothingException::class);

        ChargeTrip::make()->handle($trip);
    }

    #[Test]
    public function an_authorized_payment_pays_a_final_fare_of_the_same_amount(): void
    {
        $trip = $this->completedTrip(2000);
        $authorized = $this->authorizedPayment($trip, 2000);

        $payment = ChargeTrip::make()->handle($trip)->sole();

        $this->assertModelIs($authorized, $payment);
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertSame($authorized->provider_reference_id, $payment->provider_reference_id);
        $this->assertSame([['payment' => $authorized->id, 'amount' => '2000', 'currency' => $trip->currency]], $this->provider->paid());
        $this->assertSame(1, Payment::query()->count());
        $this->assertTrue($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function a_cancelled_payment_of_an_earlier_match_is_not_sent_to_the_provider(): void
    {
        $trip = $this->completedTrip(2000);
        $cancelled = Payment::factory()->cancelled()->create(['trip_id' => $trip->id, 'currency' => $trip->currency]);
        $authorized = $this->authorizedPayment($trip, 2000);

        $payment = ChargeTrip::make()->handle($trip)->sole();

        $this->assertModelIs($authorized, $payment);
        $this->assertSame(PaymentStatus::Cancelled, $cancelled->fresh()->status);
        $this->assertSame([['payment' => $authorized->id, 'amount' => '2000', 'currency' => $trip->currency]], $this->provider->paid());
    }

    #[Test]
    public function a_final_fare_below_the_authorized_amount_lowers_the_amount_of_the_payment(): void
    {
        $trip = $this->completedTrip(1500);
        $authorized = $this->authorizedPayment($trip, 2000);

        $payment = ChargeTrip::make()->handle($trip)->sole();

        $this->assertModelIs($authorized, $payment);
        $this->assertTrue($authorized->fresh()->amount->equals($trip->final_fare));
        $this->assertSame(PaymentStatus::Succeeded, $authorized->fresh()->status);
        $this->assertSame([['payment' => $authorized->id, 'amount' => '1500', 'currency' => $trip->currency]], $this->provider->paid());
        $this->assertSame(1, Payment::query()->count());
        $this->assertTrue($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function a_final_fare_above_the_authorized_amount_makes_a_second_payment_for_the_rest(): void
    {
        $trip = $this->completedTrip(2600);
        $authorized = $this->authorizedPayment($trip, 2000);

        $payments = ChargeTrip::make()->handle($trip);

        $this->assertCount(2, $payments);
        $second = $payments->last();
        $this->assertModelIs($authorized, $payments->first());
        $this->assertModelIsNot($authorized, $second);
        $this->assertTrue($authorized->fresh()->amount->equals(Money::fromInt(2000, new Currency($trip->currency))));
        $this->assertTrue($second->amount->equals(Money::fromInt(600, new Currency($trip->currency))));
        $this->assertSame($trip->rider->billingProfile->default_payment_method_id, $second->payment_method_id);
        $this->assertSame([PaymentStatus::Succeeded, PaymentStatus::Succeeded], $payments->pluck('status')->all());
        $this->assertSame([
            ['payment' => $authorized->id, 'amount' => '2000', 'currency' => $trip->currency],
            ['payment' => $second->id, 'amount' => '600', 'currency' => $trip->currency],
        ], $this->provider->paid());
        $this->assertTrue($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function an_authorized_payment_the_provider_refuses_is_failed_and_the_second_payment_stays_for_the_rest(): void
    {
        $trip = $this->completedTrip(2600);
        $authorized = $this->authorizedPayment($trip, 2000);
        $this->provider->declines('charge_expired_for_capture');

        $payments = ChargeTrip::make()->handle($trip);

        $this->assertSame(PaymentStatus::Failed, $authorized->fresh()->status);
        $this->assertSame(PaymentStatus::Succeeded, $payments->last()->status);
        $this->assertTrue($payments->last()->amount->equals(Money::fromInt(600, new Currency($trip->currency))));
        $this->assertTrue($trip->fresh()->is_partially_paid);
    }

    #[Test]
    public function a_retry_of_an_authorized_payment_with_no_answer_moves_the_money_once(): void
    {
        $trip = $this->completedTrip(1500);
        $authorized = $this->authorizedPayment($trip, 2000);
        $this->provider->timesOut();
        ChargeTrip::make()->handle($trip);
        $this->assertSame(PaymentStatus::Authorized, $authorized->fresh()->status);

        $retried = ChargeTrip::make()->handle($trip->fresh())->sole();

        $this->assertModelIs($authorized, $retried);
        $this->assertSame(PaymentStatus::Succeeded, $retried->status);
        $this->assertCount(1, $this->provider->paid());
        $this->assertSame(1, Payment::query()->count());
    }

    #[Test]
    public function a_rider_with_no_default_payment_method_throws_and_gets_no_payment(): void
    {
        $trip = $this->completedTrip(2000, User::factory()->create());

        try {
            ChargeTrip::make()->handle($trip);
            $this->fail('A rider with no default payment method was charged.');
        } catch (PaymentMethodRequiredException) {
            $this->assertSame(0, Payment::query()->count());
            $this->assertSame(0, $this->provider->callCount());
        }
    }

    #[Test]
    public function an_authorized_payment_still_pays_when_the_rest_has_no_payment_method(): void
    {
        $trip = $this->completedTrip(2600);
        $authorized = $this->authorizedPayment($trip, 2000);
        $billingProfile = $trip->rider->billingProfile;
        $billingProfile->default_payment_method_id = null;
        $billingProfile->save();

        try {
            ChargeTrip::make()->handle($trip->fresh());
            $this->fail('The rest was charged with no default payment method.');
        } catch (PaymentMethodRequiredException) {
            $this->assertSame(PaymentStatus::Succeeded, $authorized->fresh()->status);
            $this->assertSame(1, Payment::query()->count());
        }
    }

    #[Test]
    public function a_new_payment_is_on_the_given_payment_method_and_not_on_the_default(): void
    {
        $trip = $this->completedTrip(2000);
        $billingProfile = $trip->rider->billingProfile;
        $chosen = PaymentMethod::factory()->for($billingProfile)->create();

        $payment = ChargeTrip::make()->handle($trip, $chosen)->sole();

        $this->assertSame($chosen->id, $payment->payment_method_id);
        $this->assertSame($billingProfile->id, $payment->billing_profile_id);
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
    }

    #[Test]
    public function inside_a_transaction_the_provider_waits_for_the_commit(): void
    {
        $trip = $this->completedTrip(2000);

        DB::transaction(function () use ($trip): void {
            $payment = ChargeTrip::make()->handle($trip)->sole();

            $this->assertSame(PaymentStatus::Pending, $payment->status);
            $this->assertSame(0, $this->provider->callCount());
        });

        $this->assertSame(PaymentStatus::Succeeded, Payment::query()->sole()->status);
    }

    private function authorizedPayment(Trip $trip, int $amount): Payment
    {
        return Payment::factory()->authorized()->create([
            'trip_id' => $trip->id,
            'billing_profile_id' => $trip->rider->billingProfile->id,
            'payment_method_id' => $trip->rider->billingProfile->default_payment_method_id,
            'currency' => $trip->currency,
            'amount' => Money::fromInt($amount, new Currency($trip->currency)),
        ]);
    }

    private function completedTrip(int $finalFare, ?User $rider = null): Trip
    {
        $trip = Trip::factory()->completed()->create(['rider_id' => $rider ?? $this->riderWithPaymentMethod()]);
        $trip->update(['final_fare' => Money::fromInt($finalFare, new Currency($trip->currency))]);

        return $trip;
    }
}
