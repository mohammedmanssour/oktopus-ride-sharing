<?php

namespace Modules\Billing\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Events\TripPaid;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Modules\Users\Enums\Channel;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TripPaymentsControllerTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
        CreatesUsersWithRoles,
        FakesPaymentProvider,
        RefreshDatabase;

    private FakePayments $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = $this->fakePaymentProvider()->payments();
        Event::fake([TripPaid::class]);
    }

    #[Test]
    public function a_rider_pays_an_unpaid_trip_with_a_chosen_payment_method_and_gets_the_paid_trip(): void
    {
        $trip = $this->unpaidTrip();
        $chosen = PaymentMethod::factory()->for($trip->rider->billingProfile)->create();

        $response = $this->pay($trip->rider, $trip, $chosen->id)->assertCreated();

        $payment = Payment::query()->where('status', PaymentStatus::Succeeded)->sole();
        $this->assertSame($chosen->id, $payment->payment_method_id);
        $response->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.is_fully_paid', true)
            ->assertJsonCount(2, 'data.payments.data')
            ->assertJsonPath('data.payments.data.1.id', $payment->id)
            ->assertJsonPath('data.payments.data.1.status', 'succeeded');
        Event::assertDispatchedTimes(TripPaid::class, 1);
        Event::assertDispatched(TripPaid::class, fn (TripPaid $event): bool => $event->trip->is($trip));
    }

    #[Test]
    public function a_refused_payment_method_gives_422_and_no_trip_paid(): void
    {
        $trip = $this->unpaidTrip();
        $this->provider->declines();

        $this->pay($trip->rider, $trip, $trip->rider->billingProfile->default_payment_method_id)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Your payment method was refused. Try another payment method.');

        $this->assertFalse($trip->fresh()->is_fully_paid);
        Event::assertNotDispatched(TripPaid::class);
    }

    #[Test]
    public function a_fully_paid_trip_gives_409_and_no_trip_paid(): void
    {
        $trip = $this->unpaidTrip();
        Payment::factory()->for($trip)->succeeded()->create(['amount' => $trip->final_fare]);

        $this->pay($trip->rider, $trip, $trip->rider->billingProfile->default_payment_method_id)
            ->assertConflict()
            ->assertJsonPath('message', 'This trip has nothing to pay.');

        $this->assertSame(0, $this->provider->callCount());
        Event::assertNotDispatched(TripPaid::class);
    }

    #[Test]
    public function another_rider_gets_404_and_pays_nothing(): void
    {
        $trip = $this->unpaidTrip();
        $other = $this->riderWithPaymentMethod();

        $this->pay($other, $trip, $other->billingProfile->default_payment_method_id)->assertNotFound();

        $this->assertSame(0, $this->provider->callCount());
        Event::assertNotDispatched(TripPaid::class);
    }

    #[Test]
    public function a_payment_method_of_another_rider_gives_422_and_pays_nothing(): void
    {
        $trip = $this->unpaidTrip();
        $other = $this->riderWithPaymentMethod();

        $this->pay($trip->rider, $trip, $other->billingProfile->default_payment_method_id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_method_id']);

        $this->assertSame(0, $this->provider->callCount());
    }

    #[Test]
    public function a_driver_app_credential_cannot_pay_a_trip(): void
    {
        $trip = $this->unpaidTrip();

        $this->withToken($this->tokenFor($trip->rider, Channel::DriverApp))
            ->postJson(route('trips.payments.store', $trip), ['payment_method_id' => $trip->rider->billingProfile->default_payment_method_id])
            ->assertForbidden();

        $this->assertSame(0, $this->provider->callCount());
    }

    #[Test]
    public function a_guest_cannot_pay_a_trip(): void
    {
        $this->postJson(route('trips.payments.store', $this->unpaidTrip()))->assertUnauthorized();
    }

    private function pay(User $rider, Trip $trip, int $paymentMethodId): TestResponse
    {
        return $this->withToken($this->tokenFor($rider, Channel::UserApp))
            ->postJson(route('trips.payments.store', $trip), ['payment_method_id' => $paymentMethodId]);
    }

    /**
     * A completed trip with a failed payment of its final fare.
     */
    private function unpaidTrip(): Trip
    {
        $trip = Trip::factory()->completed()->create(['rider_id' => $this->riderWithPaymentMethod()->id]);
        $trip->update(['final_fare' => Money::fromInt(2000, new Currency($trip->currency))]);
        Payment::factory()->for($trip)->failed()->create(['amount' => $trip->final_fare]);

        return $trip;
    }
}
