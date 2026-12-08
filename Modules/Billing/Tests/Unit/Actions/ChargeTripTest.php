<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Actions\ChargeTrip;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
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

        $payment = ChargeTrip::make()->handle($trip);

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

        $payment = ChargeTrip::make()->handle($trip);

        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertStringStartsWith('pi_fake_', $payment->provider_reference_id);
        $this->assertFalse($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function a_payment_with_no_answer_stays_pending_and_throws_nothing(): void
    {
        $trip = $this->completedTrip(2000);
        $this->provider->timesOut();

        $payment = ChargeTrip::make()->handle($trip);

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->provider_reference_id);
    }

    #[Test]
    public function a_retry_of_a_pending_payment_uses_the_same_payment_and_moves_the_money_once(): void
    {
        $trip = $this->completedTrip(2000);
        $this->provider->timesOut();
        $pending = ChargeTrip::make()->handle($trip);

        $retried = ChargeTrip::make()->handle($trip->fresh());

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
        $failed = ChargeTrip::make()->handle($trip);

        $second = ChargeTrip::make()->handle($trip->fresh());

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

        $payment = ChargeTrip::make()->handle($trip);

        $this->assertTrue($payment->amount->equals(Money::fromInt(500, new Currency($trip->currency))));
        $this->assertTrue($trip->fresh()->is_fully_paid);
    }

    #[Test]
    public function a_fully_paid_trip_gets_no_payment(): void
    {
        $trip = $this->completedTrip(2000);
        ChargeTrip::make()->handle($trip);

        $this->assertNull(ChargeTrip::make()->handle($trip->fresh()));
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, $this->provider->callCount());
    }

    #[Test]
    public function a_rider_with_no_default_payment_method_gets_no_payment(): void
    {
        $trip = $this->completedTrip(2000, User::factory()->create());

        $this->assertNull(ChargeTrip::make()->handle($trip));
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $this->provider->callCount());
    }

    #[Test]
    public function inside_a_transaction_the_provider_waits_for_the_commit(): void
    {
        $trip = $this->completedTrip(2000);

        DB::transaction(function () use ($trip): void {
            $payment = ChargeTrip::make()->handle($trip);

            $this->assertSame(PaymentStatus::Pending, $payment->status);
            $this->assertSame(0, $this->provider->callCount());
        });

        $this->assertSame(PaymentStatus::Succeeded, Payment::query()->sole()->status);
    }

    private function completedTrip(int $finalFare, ?User $rider = null): Trip
    {
        $trip = Trip::factory()->completed()->create(['rider_id' => $rider ?? $this->riderWithPaymentMethod()]);
        $trip->update(['final_fare' => Money::fromInt($finalFare, new Currency($trip->currency))]);

        return $trip;
    }
}
