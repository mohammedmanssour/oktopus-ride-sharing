<?php

namespace Modules\Trips\Tests\Unit\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Modules\Billing\Actions\ChargeTrip;
use Modules\Billing\Enums\LedgerEntryStatus;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\LedgerEntry;
use Modules\Billing\Tests\Support\CreatesRidersWithPaymentMethods;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Cities\Models\Tariff;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Trips\Actions\CompleteTrip;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class CompleteTripTest extends TestCase
{
    use CreatesRidersWithPaymentMethods,
        FakesPaymentProvider,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    /**
     * Picked up at 09:45, completed at 10:00: 900 seconds.
     * 500 + 200 × 12.345 (2,469) + 50 × 900 ÷ 60 (750) = 3,719.
     */
    #[Test]
    public function the_driver_completes_a_trip_in_progress_with_the_final_fare_and_goes_back_online(): void
    {
        $trip = $this->tripInProgress(Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->create());
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        $driver = User::query()->findOrFail($trip->driver_id);

        $completed = CompleteTrip::make()->handle($driver, $trip);

        $this->assertModelIs($trip, $completed);
        $this->assertSame($driver, $completed->driver);
        $this->assertSame(TripStatus::Completed, $completed->status);
        $trip->refresh();
        $this->assertSame(TripStatus::Completed, $trip->status);
        $this->assertSame('2027-03-10 10:00:00', $trip->completed_at->toDateTimeString());
        $this->assertSame('3719', $trip->final_fare->getAmount());
        $this->assertSame('AED', $trip->final_fare->getCurrency()->getCode());
        $online = DriverStatusChange::query()->where('previous_id', $busy->id)->sole();
        $this->assertSame(DriverStatus::Online, $online->status);
    }

    /**
     * An admin changed the city's prices during the trip; the trip keeps the tariff of its request.
     */
    #[Test]
    public function the_final_fare_uses_the_tariff_of_the_request_and_not_the_citys_newer_tariff(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->create();
        $trip = $this->tripInProgress($tariff);
        Tariff::factory()->for($tariff->city)->fares(baseFare: 9000, perKmFare: 900, perMinuteFare: 900, minimumFare: 9000)->current()->create();
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        CompleteTrip::make()->handle($trip->driver, $trip);

        $this->assertSame('3719', $trip->fresh()->final_fare->getAmount());
    }

    /**
     * The distance from the request (here the straight-line distance), with no new measure, and the per-minute
     * part from the pickup, though the estimate had none: 500 + 2,469 + 750 = 3,719.
     */
    #[Test]
    public function an_approximate_trip_uses_the_distance_from_the_request_and_has_a_per_minute_part(): void
    {
        $trip = $this->tripInProgress(
            Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->create(),
            approximate: true,
        );
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        CompleteTrip::make()->handle($trip->driver, $trip);

        $this->assertSame('3719', $trip->fresh()->final_fare->getAmount());
    }

    /**
     * 300 + 100 × 1 (100) + 30 × 120 ÷ 60 (60) = 460, below the minimum fare.
     */
    #[Test]
    public function the_minimum_fare_wins_for_a_short_trip(): void
    {
        $tariff = Tariff::factory()->fares(baseFare: 300, perKmFare: 100, perMinuteFare: 30, minimumFare: 1500)->create();
        $trip = $this->tripInProgress($tariff, metres: 1_000, pickedUpAt: '2027-03-10 09:58:00');
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        CompleteTrip::make()->handle($trip->driver, $trip);

        $this->assertSame('1500', $trip->fresh()->final_fare->getAmount());
    }

    #[Test]
    public function another_driver_gets_not_found(): void
    {
        $trip = $this->tripInProgress(Tariff::factory()->create());

        $this->assertNotFound(User::factory()->create(), $trip);
    }

    #[Test]
    public function the_rider_of_the_trip_gets_not_found(): void
    {
        $trip = $this->tripInProgress(Tariff::factory()->create());

        $this->assertNotFound($trip->rider, $trip);
    }

    #[Test]
    public function a_trip_that_is_not_in_progress_cannot_complete_and_the_driver_stays_busy(): void
    {
        $trip = Trip::factory()->enRoute()->create();
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        $thrown = $this->complete($trip->driver, $trip);

        $this->assertInstanceOf(TripMoveNotAllowedException::class, $thrown);
        $this->assertSame('This trip cannot move to completed now.', $thrown->getMessage());
        $this->assertSame(TripStatus::EnRoute, $trip->fresh()->status);
        $this->assertDriverStaysBusy($busy);
    }

    #[Test]
    public function a_failure_of_the_driver_release_leaves_the_trip_in_progress_with_no_final_fare(): void
    {
        $trip = $this->tripInProgress(Tariff::factory()->create());
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        ChangeDriverStatus::shouldRun()->andThrow(new ParallelStatusChangeException);

        $this->assertInstanceOf(ParallelStatusChangeException::class, $this->complete($trip->driver, $trip));

        $this->assertStaysInProgress($trip);
        $this->assertDriverStaysBusy($busy);
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    /**
     * The loaded trip still says in progress; a parallel completion moved the row since. The driver release
     * of this call rolls back with the refused completion.
     */
    #[Test]
    public function a_trip_completed_after_it_was_loaded_cannot_complete_again_and_its_release_rolls_back(): void
    {
        $trip = $this->tripInProgress(Tariff::factory()->create());
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        Trip::query()->whereKey($trip->id)->update(['status' => TripStatus::Completed, 'completed_at' => '2027-03-10 09:59:00', 'final_fare' => 1234]);

        $this->assertInstanceOf(TripMoveNotAllowedException::class, $this->complete($trip->driver, $trip));

        $trip->refresh();
        $this->assertSame('2027-03-10 09:59:00', $trip->completed_at->toDateTimeString());
        $this->assertSame('1234', $trip->final_fare->getAmount());
        $this->assertDriverStaysBusy($busy);
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    /**
     * 500 + 2,469 + 750 = 3,719, as in the first test.
     */
    #[Test]
    public function the_completion_takes_one_payment_of_the_final_fare_from_the_riders_default_payment_method(): void
    {
        $provider = $this->fakePaymentProvider();
        $trip = $this->tripInProgress(
            Tariff::factory()->fares(baseFare: 500, perKmFare: 200, perMinuteFare: 50, minimumFare: 1000)->create(),
            rider: $rider = $this->riderWithPaymentMethod(),
        );
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        CompleteTrip::make()->handle($trip->driver, $trip);

        $payment = LedgerEntry::query()->sole();
        $this->assertSame($trip->id, $payment->trip_id);
        $this->assertSame($rider->billingProfile->id, $payment->billing_profile_id);
        $this->assertSame(LedgerEntryStatus::Succeeded, $payment->status);
        $this->assertSame('3719', $payment->amount->getAmount());
        $this->assertSame('AED', $payment->currency);
        $this->assertSame([[
            'key' => "trip-{$trip->id}-payment-1",
            'amount' => '3719',
            'currency' => 'AED',
            'payment_method' => $rider->billingProfile->defaultPaymentMethod->provider_reference,
        ]], $provider->payments()->moved());
    }

    #[Test]
    public function a_declined_card_leaves_the_trip_completed_the_driver_online_and_the_payment_failed(): void
    {
        $this->fakePaymentProvider()->payments()->declines('insufficient_funds');
        $trip = $this->tripInProgress(Tariff::factory()->create(), rider: $this->riderWithPaymentMethod());
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        $this->assertNull($this->complete($trip->driver, $trip));

        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
        $this->assertSame(DriverStatus::Online, DriverStatusChange::query()->where('previous_id', $busy->id)->sole()->status);
        $payment = LedgerEntry::query()->sole();
        $this->assertSame(LedgerEntryStatus::Failed, $payment->status);
        $this->assertSame('insufficient_funds', $payment->failure_code);
    }

    #[Test]
    public function a_provider_timeout_leaves_the_trip_completed_the_driver_online_and_the_payment_pending(): void
    {
        $this->fakePaymentProvider()->payments()->timesOut();
        $trip = $this->tripInProgress(Tariff::factory()->create(), rider: $this->riderWithPaymentMethod());
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        $this->assertNull($this->complete($trip->driver, $trip));

        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
        $this->assertSame(DriverStatus::Online, DriverStatusChange::query()->where('previous_id', $busy->id)->sole()->status);
        $this->assertSame(LedgerEntryStatus::Pending, LedgerEntry::query()->sole()->status);
    }

    /**
     * The payment is sent after the commit, so its failure cannot undo the completion. The error is reported.
     */
    #[Test]
    public function an_error_while_the_payment_is_sent_leaves_the_trip_completed_and_the_payment_pending(): void
    {
        Exceptions::fake();
        Billing::shouldReceive('payments')->andThrow(new RuntimeException('The payment provider adapter broke.'));
        $trip = $this->tripInProgress(Tariff::factory()->create(), rider: $this->riderWithPaymentMethod());
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        $this->assertNull($this->complete($trip->driver, $trip));

        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
        $this->assertSame(DriverStatus::Online, DriverStatusChange::query()->where('previous_id', $busy->id)->sole()->status);
        $this->assertSame(LedgerEntryStatus::Pending, LedgerEntry::query()->sole()->status);
        Exceptions::assertReported(RuntimeException::class);
    }

    /**
     * The ledger entry and the completion are in one transaction: a trip is never completed without its payment
     * in the ledger.
     */
    #[Test]
    public function a_failure_of_the_ledger_entry_leaves_the_trip_in_progress_and_the_driver_busy(): void
    {
        $trip = $this->tripInProgress(Tariff::factory()->create(), rider: $this->riderWithPaymentMethod());
        $busy = DriverStatusChange::factory()->for($trip->driver)->busy()->create();
        ChargeTrip::shouldRun()->andThrow(new RuntimeException('The ledger entry was not written.'));

        $this->assertInstanceOf(RuntimeException::class, $this->complete($trip->driver, $trip));

        $this->assertStaysInProgress($trip);
        $this->assertDriverStaysBusy($busy);
    }

    /**
     * The rider's last card was detached at the provider during the trip.
     */
    #[Test]
    public function a_rider_with_no_payment_method_leaves_the_trip_completed_with_a_failed_payment_and_no_provider_call(): void
    {
        $provider = $this->fakePaymentProvider();
        $trip = $this->tripInProgress(Tariff::factory()->create());
        DriverStatusChange::factory()->for($trip->driver)->busy()->create();

        CompleteTrip::make()->handle($trip->driver, $trip);

        $this->assertSame(TripStatus::Completed, $trip->fresh()->status);
        $payment = LedgerEntry::query()->sole();
        $this->assertSame(LedgerEntryStatus::Failed, $payment->status);
        $this->assertSame('no_payment_method', $payment->failure_code);
        $this->assertSame(0, $provider->payments()->callCount());
    }

    private function tripInProgress(Tariff $tariff, int $metres = 12_345, string $pickedUpAt = '2027-03-10 09:45:00', bool $approximate = false, ?User $rider = null): Trip
    {
        $factory = Trip::factory()->inProgress();

        if ($rider) {
            $factory = $factory->for($rider, 'rider');
        }

        if ($approximate) {
            $factory = $factory->approximate();
        }

        return $factory->create([
            'city_id' => $tariff->city_id,
            'tariff_id' => $tariff->id,
            'distance_metres' => $metres,
            'picked_up_at' => $pickedUpAt,
        ]);
    }

    private function complete(User $driver, Trip $trip): ?Throwable
    {
        try {
            CompleteTrip::make()->handle($driver, $trip);
        } catch (Throwable $thrown) {
            return $thrown;
        }

        return null;
    }

    private function assertNotFound(User $user, Trip $trip): void
    {
        $thrown = $this->complete($user, $trip);

        $this->assertInstanceOf(ModelNotFoundException::class, $thrown);
        $this->assertSame('No query results for model ['.Trip::class."] {$trip->id}", $thrown->getMessage());
        $this->assertStaysInProgress($trip);
    }

    private function assertStaysInProgress(Trip $trip): void
    {
        $trip->refresh();
        $this->assertSame(TripStatus::InProgress, $trip->status);
        $this->assertNull($trip->completed_at);
        $this->assertNull($trip->final_fare);
    }

    private function assertDriverStaysBusy(DriverStatusChange $busy): void
    {
        $this->assertSame(0, DriverStatusChange::query()->where('previous_id', $busy->id)->count());
        $this->assertSame(DriverStatus::Busy, $busy->user->fresh()->currentStatus()->status);
    }
}
