<?php

namespace Modules\Billing\Tests\Feature\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Billing\Listeners\ChargeTripListener;
use Modules\Billing\Listeners\NotifyRiderOfFailedPaymentListener;
use Modules\Billing\Models\Payment;
use Modules\Billing\Notifications\TripPaymentFailedNotification;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Shared\Support\Money;
use Modules\Trips\Events\TripCompleted;
use Modules\Trips\Models\Trip;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NotifyRiderOfFailedPaymentListenerTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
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
        $this->assertInstanceOf(ShouldQueue::class, new NotifyRiderOfFailedPaymentListener);
    }

    #[Test]
    public function a_refused_payment_emails_the_rider_once_with_what_the_trip_owes(): void
    {
        $trip = $this->completedTrip(2000);
        Payment::factory()->succeeded()->create(['trip_id' => $trip->id, 'amount' => Money::fromInt(500, new Currency($trip->currency))]);
        $this->provider->declines();

        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));

        Notification::assertSentToTimes($trip->rider, TripPaymentFailedNotification::class, 1);
        Notification::assertSentTo($trip->rider, function (TripPaymentFailedNotification $notification, array $channels) use ($trip): bool {
            $mail = $notification->toMail($trip->rider);
            $owed = Money::fromInt(1500, new Currency($trip->currency))->format();

            return $channels === ['mail']
                && $mail->subject === 'The payment for your trip failed'
                && $mail->introLines === [
                    "We could not take {$owed} for your trip from your payment method.",
                    'Pay for this trip before you request a new trip.',
                ];
        });
    }

    #[Test]
    public function a_payment_that_succeeds_sends_no_email(): void
    {
        $trip = $this->completedTrip(2000);

        (new ChargeTripListener)->handle(new TripCompleted($trip->fresh()));

        Notification::assertNotSentTo($trip->rider, TripPaymentFailedNotification::class);
    }

    private function completedTrip(int $finalFare): Trip
    {
        $trip = Trip::factory()->completed()->create(['rider_id' => $this->riderWithPaymentMethod()->id]);
        $trip->update(['final_fare' => Money::fromInt($finalFare, new Currency($trip->currency))]);

        return $trip;
    }
}
