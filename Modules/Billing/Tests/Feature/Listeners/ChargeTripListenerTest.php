<?php

namespace Modules\Billing\Tests\Feature\Listeners;

use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Events\TripPaid;
use Modules\Billing\Events\TripPaymentFailed;
use Modules\Billing\Listeners\ChargeTripListener;
use Modules\Billing\Models\Payment;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Drivers\Tests\Support\CreatesActiveDrivers;
use Modules\Shared\Support\Money;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Events\TripCompleted;
use Modules\Trips\Models\Trip;
use Modules\Users\Enums\Channel;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ChargeTripListenerTest extends TestCase
{
    use CreatesActiveDrivers,
        CreatesRidersWithPaymentMethods,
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
    public function a_completion_charges_the_final_fare_to_the_rider(): void
    {
        $trip = $this->tripInProgress();

        $this->complete($trip)->assertOk();

        $trip->refresh();
        $payment = Payment::query()->sole();
        $this->assertSame($trip->id, $payment->trip_id);
        $this->assertTrue($payment->amount->equals($trip->final_fare));
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertSame([$payment->id], array_column($this->provider->paid(), 'payment'));
        $this->assertTrue($trip->is_fully_paid);
    }

    #[Test]
    public function a_refused_payment_leaves_the_trip_completed(): void
    {
        $trip = $this->tripInProgress();
        $this->provider->declines();

        $this->complete($trip)->assertOk();

        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
        $this->assertSame(PaymentStatus::Failed, Payment::query()->sole()->status);
    }

    #[Test]
    public function the_charge_is_on_the_queue_so_the_completion_does_not_wait_for_the_provider(): void
    {
        Queue::fake([CallQueuedListener::class]);
        $trip = $this->tripInProgress();

        $this->complete($trip)->assertOk();

        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === ChargeTripListener::class);
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $this->provider->callCount());
    }

    #[Test]
    public function a_second_run_of_the_listener_charges_nothing_more(): void
    {
        $trip = $this->completedTrip();

        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));
        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));

        $this->assertSame(PaymentStatus::Succeeded, Payment::query()->sole()->status);
        $this->assertCount(1, $this->provider->paid());
        $this->assertSame(1, $this->provider->callCount());
    }

    /**
     * A worker that stops during a charge: the provider took the money, and the answer never came.
     */
    #[Test]
    public function a_second_run_after_a_charge_with_no_answer_moves_the_money_once(): void
    {
        $trip = $this->completedTrip();
        $this->provider->timesOut();

        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));
        $this->assertSame(PaymentStatus::Pending, Payment::query()->sole()->status);
        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));

        $this->assertSame(PaymentStatus::Succeeded, Payment::query()->sole()->status);
        $this->assertCount(1, $this->provider->paid());
    }

    #[Test]
    public function a_charge_that_makes_the_trip_fully_paid_dispatches_trip_paid_once(): void
    {
        Event::fake([TripPaid::class, TripPaymentFailed::class]);
        $trip = $this->completedTrip();

        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));
        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));

        Event::assertNotDispatched(TripPaymentFailed::class);
        Event::assertDispatchedTimes(TripPaid::class, 1);
        Event::assertDispatched(TripPaid::class, fn (TripPaid $event): bool => $event->trip->is($trip));
    }

    #[Test]
    public function a_refused_payment_dispatches_trip_payment_failed_and_no_trip_paid(): void
    {
        Event::fake([TripPaid::class, TripPaymentFailed::class]);
        $trip = $this->completedTrip();
        $this->provider->declines();

        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));

        Event::assertNotDispatched(TripPaid::class);
        Event::assertDispatchedTimes(TripPaymentFailed::class, 1);
        Event::assertDispatched(TripPaymentFailed::class, fn (TripPaymentFailed $event): bool => $event->trip->is($trip));
    }

    #[Test]
    public function a_payment_with_no_answer_dispatches_no_trip_paid_and_no_trip_payment_failed(): void
    {
        Event::fake([TripPaid::class, TripPaymentFailed::class]);
        $trip = $this->completedTrip();
        $this->provider->timesOut();

        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));

        Event::assertNotDispatched(TripPaid::class);
        Event::assertNotDispatched(TripPaymentFailed::class);
    }

    private function complete(Trip $trip): TestResponse
    {
        return $this->withToken($this->tokenFor($trip->driver, Channel::DriverApp))
            ->postJson(route('driver.trips.completion.store', $trip));
    }

    private function tripInProgress(): Trip
    {
        $trip = Trip::factory()->inProgress()->create([
            'rider_id' => $this->riderWithPaymentMethod()->id,
            'driver_id' => $this->driver()->id,
        ]);
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        return $trip;
    }

    private function completedTrip(): Trip
    {
        $trip = Trip::factory()->completed()->create(['rider_id' => $this->riderWithPaymentMethod()->id]);
        $trip->update(['final_fare' => Money::fromInt(2000, new Currency($trip->currency))]);

        return $trip;
    }
}
