<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Actions\AuthorizeTrip;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentAuthorizationRefusedException;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Throwable;

class AuthorizeTripTest extends TestCase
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
    public function it_reserves_the_estimate_on_the_riders_default_payment_method(): void
    {
        $trip = Trip::factory()->requested()->create(['rider_id' => $this->riderWithPaymentMethod()]);
        $billingProfile = $trip->rider->billingProfile;

        $payment = AuthorizeTrip::make()->handle($trip);

        $this->assertModelIs($payment, Payment::query()->sole());
        $this->assertSame($trip->id, $payment->trip_id);
        $this->assertSame($billingProfile->id, $payment->billing_profile_id);
        $this->assertSame($billingProfile->default_payment_method_id, $payment->payment_method_id);
        $this->assertTrue($payment->amount->equals($trip->estimate));
        $this->assertSame(PaymentStatus::Authorized, $payment->fresh()->status);
        $this->assertStringStartsWith('pi_fake_', $payment->fresh()->provider_reference_id);
        $this->assertSame([['payment' => $payment->id, 'amount' => $trip->estimate->getAmount(), 'currency' => $trip->currency]], $this->provider->authorized());
        $this->assertSame([], $this->provider->paid());
    }

    #[Test]
    public function a_refused_authorization_is_a_failed_payment_and_an_error_for_the_driver(): void
    {
        $trip = Trip::factory()->requested()->create(['rider_id' => $this->riderWithPaymentMethod()]);
        $this->provider->declines('insufficient_funds');

        $thrown = $this->authorize($trip);

        $this->assertInstanceOf(PaymentAuthorizationRefusedException::class, $thrown);
        $this->assertSame("The rider's payment method was refused. You cannot accept this trip.", $thrown->getMessage());
        $this->assertSame(PaymentStatus::Failed, Payment::query()->sole()->status);
        $this->assertSame([], $this->provider->authorized());
    }

    #[Test]
    public function an_authorization_with_no_answer_is_a_cancelled_payment_and_an_error(): void
    {
        $trip = Trip::factory()->requested()->create(['rider_id' => $this->riderWithPaymentMethod()]);
        $this->provider->timesOut();

        $this->assertInstanceOf(PaymentProviderUnavailableException::class, $this->authorize($trip));

        $payment = Payment::query()->sole();
        $this->assertSame(PaymentStatus::Cancelled, $payment->status);
        $this->assertNull($payment->provider_reference_id);
    }

    #[Test]
    public function a_rider_with_no_default_payment_method_gets_no_payment(): void
    {
        $trip = Trip::factory()->requested()->create(['rider_id' => User::factory()->create()]);

        $this->assertInstanceOf(PaymentMethodRequiredException::class, $this->authorize($trip));

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $this->provider->callCount());
    }

    private function authorize(Trip $trip): ?Throwable
    {
        try {
            AuthorizeTrip::make()->handle($trip);
        } catch (Throwable $thrown) {
            return $thrown;
        }

        return null;
    }
}
