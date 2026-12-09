<?php

namespace Modules\Trips\Tests\Feature\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Billing\Events\TripPaid;
use Modules\Billing\Events\TripPaymentFailed;
use Modules\Billing\Listeners\ChargeTripListener;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Shared\Support\Money;
use Modules\Trips\Events\TripCompleted;
use Modules\Trips\Listeners\SendTripReceiptListener;
use Modules\Trips\Models\Trip;
use Modules\Trips\Notifications\TripReceiptNotification;
use Modules\Users\Enums\Channel;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendTripReceiptListenerTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
        CreatesUsersWithRoles,
        FakesPaymentProvider,
        RefreshDatabase;

    private FakePayments $provider;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->provider = $this->fakePaymentProvider()->payments();
    }

    #[Test]
    public function it_is_queued(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new SendTripReceiptListener);
    }

    #[Test]
    public function trip_paid_emails_the_rider_the_receipt_with_the_distance_the_estimate_the_final_fare_and_the_payment_status(): void
    {
        $trip = $this->completedTrip(estimate: 1850, finalFare: 2005, distanceMetres: 12345);

        event(new TripPaid($trip));

        Notification::assertSentToTimes($trip->rider, TripReceiptNotification::class, 1);
        Notification::assertSentTo($trip->rider, function (TripReceiptNotification $notification, array $channels) use ($trip): bool {
            $mail = $notification->toMail($trip->rider);

            return $channels === ['mail']
                && $mail->subject === 'The receipt for your trip'
                && $mail->greeting === "Hello {$trip->rider->name},"
                && $mail->introLines === [
                    'Thank you for your trip.',
                    'Distance: 12.3 km',
                    'Estimate: '.Money::fromInt(1850, new Currency($trip->currency))->format(),
                    'Final fare: '.Money::fromInt(2005, new Currency($trip->currency))->format(),
                    'Payment status: Paid',
                ];
        });
    }

    #[Test]
    public function the_amounts_show_the_minor_units_exactly(): void
    {
        $trip = $this->completedTrip(estimate: 1850, finalFare: 2005, distanceMetres: 900);
        $trip->update(['currency' => 'USD']);

        $lines = (new TripReceiptNotification($trip->fresh()))->toMail($trip->rider)->introLines;

        $this->assertContains('Estimate: $18.50', $lines);
        $this->assertContains('Final fare: $20.05', $lines);
        $this->assertContains('Distance: 0.9 km', $lines);
    }

    #[Test]
    public function a_charge_that_pays_the_trip_sends_one_receipt_also_when_the_job_runs_twice(): void
    {
        $trip = $this->completedTrip(estimate: 2000, finalFare: 2000, distanceMetres: 917);

        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));
        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));

        Notification::assertSentToTimes($trip->rider, TripReceiptNotification::class, 1);
    }

    #[Test]
    public function a_refused_payment_sends_no_receipt_until_the_rider_pays(): void
    {
        $trip = $this->completedTrip(estimate: 2000, finalFare: 2000, distanceMetres: 917);
        $this->provider->declines();
        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));
        Notification::assertNotSentTo($trip->rider, TripReceiptNotification::class);

        $this->fakePaymentProvider();
        $this->withToken($this->tokenFor($trip->rider, Channel::UserApp))
            ->postJson(route('trips.payments.store', $trip), ['payment_method_id' => PaymentMethod::query()->sole()->id])
            ->assertCreated();

        Notification::assertSentToTimes($trip->rider, TripReceiptNotification::class, 1);
    }

    #[Test]
    public function trip_payment_failed_sends_no_receipt(): void
    {
        $trip = $this->completedTrip(estimate: 2000, finalFare: 2000, distanceMetres: 917);

        event(new TripPaymentFailed($trip));

        Notification::assertNotSentTo($trip->rider, TripReceiptNotification::class);
    }

    private function completedTrip(int $estimate, int $finalFare, int $distanceMetres): Trip
    {
        $trip = Trip::factory()->completed()->create(['rider_id' => $this->riderWithPaymentMethod()->id, 'distance_metres' => $distanceMetres]);
        $currency = new Currency($trip->currency);
        $trip->update(['estimate' => Money::fromInt($estimate, $currency), 'final_fare' => Money::fromInt($finalFare, $currency)]);

        return $trip;
    }
}
