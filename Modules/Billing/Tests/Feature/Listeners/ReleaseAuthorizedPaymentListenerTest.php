<?php

namespace Modules\Billing\Tests\Feature\Listeners;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Drivers\Tests\Support\CreatesActiveDrivers;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Models\Trip;
use Modules\Users\Enums\Channel;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReleaseAuthorizedPaymentListenerTest extends TestCase
{
    use CreatesActiveDrivers,
        CreatesUsersWithRoles,
        FakesPaymentProvider,
        RefreshDatabase;

    private FakePayments $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = $this->fakePaymentProvider()->payments();
    }

    #[Test]
    public function a_cancel_by_the_rider_gives_the_authorized_money_back(): void
    {
        $trip = $this->matchedTrip();
        $payment = Payment::factory()->authorized()->create(['trip_id' => $trip->id]);

        $this->withToken($this->tokenFor($trip->rider, Channel::UserApp))
            ->postJson(route('trips.cancellation.store', $trip))
            ->assertOk();

        $this->assertSame(PaymentStatus::Released, $payment->fresh()->status);
        $this->assertSame([$payment->id], array_column($this->provider->released(), 'payment'));
    }

    #[Test]
    public function a_cancel_by_the_driver_gives_the_authorized_money_back(): void
    {
        $trip = $this->matchedTrip();
        $payment = Payment::factory()->authorized()->create(['trip_id' => $trip->id]);

        $this->withToken($this->tokenFor($trip->driver, Channel::DriverApp))
            ->postJson(route('driver.trips.cancellation.store', $trip))
            ->assertOk();

        $this->assertSame(PaymentStatus::Released, $payment->fresh()->status);
        $this->assertSame([$payment->id], array_column($this->provider->released(), 'payment'));
    }

    #[Test]
    public function a_cancel_the_provider_does_not_answer_still_cancels_the_trip_and_the_payment_stays_authorized(): void
    {
        $trip = $this->matchedTrip();
        $payment = Payment::factory()->authorized()->create(['trip_id' => $trip->id]);
        $this->provider->timesOut();

        $this->withToken($this->tokenFor($trip->rider, Channel::UserApp))
            ->postJson(route('trips.cancellation.store', $trip))
            ->assertOk();

        $this->assertSame(TripStatus::Cancelled, $trip->fresh()->status);
        $this->assertSame(PaymentStatus::Authorized, $payment->fresh()->status);
    }

    #[Test]
    public function a_payment_that_is_not_authorized_is_not_sent_to_the_provider(): void
    {
        $trip = $this->matchedTrip();
        $payment = Payment::factory()->failed()->create(['trip_id' => $trip->id]);

        $this->withToken($this->tokenFor($trip->rider, Channel::UserApp))
            ->postJson(route('trips.cancellation.store', $trip))
            ->assertOk();

        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertSame(0, $this->provider->callCount());
    }

    private function matchedTrip(): Trip
    {
        $trip = Trip::factory()->matched()->create(['driver_id' => $this->driver()->id]);
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        return $trip;
    }
}
