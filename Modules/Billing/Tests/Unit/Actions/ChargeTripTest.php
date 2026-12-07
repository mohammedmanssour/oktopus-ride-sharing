<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Actions\ChargeTrip;
use Modules\Billing\Enums\LedgerEntryStatus;
use Modules\Billing\Enums\LedgerEntryType;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\LedgerEntry;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ChargeTripTest extends TestCase
{
    use FakesPaymentProvider,
        RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function the_rider_pays_the_final_fare_once_from_the_default_payment_method(): void
    {
        $provider = $this->fakePaymentProvider();
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $trip = $this->completedTrip($profile->user);

        $payment = ChargeTrip::make()->handle($trip);

        $this->assertModelIs(LedgerEntry::query()->sole(), $payment);
        $payment->refresh();
        $this->assertSame($trip->id, $payment->trip_id);
        $this->assertSame($profile->id, $payment->billing_profile_id);
        $this->assertSame($profile->default_payment_method_id, $payment->payment_method_id);
        $this->assertSame(LedgerEntryType::Payment, $payment->type);
        $this->assertSame(LedgerEntryStatus::Succeeded, $payment->status);
        $this->assertSame('3719', $payment->amount->getAmount());
        $this->assertSame('AED', $payment->currency);
        $this->assertSame("trip-{$trip->id}-payment-1", $payment->idempotency_key);
        $this->assertStringStartsWith('pi_fake_', $payment->provider_reference);
        $this->assertNull($payment->failure_code);
        $this->assertSame('2027-03-10 10:00:00', $payment->settled_at->toDateTimeString());
        $this->assertSame([[
            'key' => "trip-{$trip->id}-payment-1",
            'amount' => '3719',
            'currency' => 'AED',
            'payment_method' => $profile->defaultPaymentMethod->provider_reference,
        ]], $provider->payments()->moved());
    }

    /**
     * A rollback cannot undo money that moved, so the provider call waits for the commit.
     */
    #[Test]
    public function inside_a_transaction_the_entry_is_pending_and_the_provider_is_called_after_the_commit(): void
    {
        $provider = $this->fakePaymentProvider();
        $trip = $this->completedTrip(BillingProfile::factory()->withDefaultPaymentMethod()->create()->user);

        DB::transaction(function () use ($trip, $provider): void {
            $payment = ChargeTrip::make()->handle($trip);

            $this->assertSame(LedgerEntryStatus::Pending, $payment->status);
            $this->assertNull($payment->settled_at);
            $this->assertSame(0, $provider->payments()->callCount());
        });

        $this->assertSame(1, $provider->payments()->callCount());
        $this->assertSame(LedgerEntryStatus::Succeeded, LedgerEntry::query()->sole()->status);
    }

    #[Test]
    public function a_transaction_that_rolls_back_writes_no_entry_and_calls_no_provider(): void
    {
        $provider = $this->fakePaymentProvider();
        $trip = $this->completedTrip(BillingProfile::factory()->withDefaultPaymentMethod()->create()->user);

        DB::beginTransaction();
        ChargeTrip::make()->handle($trip);
        DB::rollBack();

        $this->assertSame(0, LedgerEntry::query()->count());
        $this->assertSame(0, $provider->payments()->callCount());
    }

    #[Test]
    public function a_payment_the_provider_refuses_fails_with_the_failure_code_and_moves_no_money(): void
    {
        $provider = $this->fakePaymentProvider();
        $provider->payments()->declines('insufficient_funds');
        $trip = $this->completedTrip(BillingProfile::factory()->withDefaultPaymentMethod()->create()->user);

        $payment = ChargeTrip::make()->handle($trip)->refresh();

        $this->assertSame(LedgerEntryStatus::Failed, $payment->status);
        $this->assertSame('insufficient_funds', $payment->failure_code);
        $this->assertSame('2027-03-10 10:00:00', $payment->settled_at->toDateTimeString());
        $this->assertSame([], $provider->payments()->moved());
    }

    /**
     * A provider timeout is not a failure and not a success.
     */
    #[Test]
    public function a_payment_with_no_answer_stays_pending(): void
    {
        $this->fakePaymentProvider()->payments()->timesOut();
        $trip = $this->completedTrip(BillingProfile::factory()->withDefaultPaymentMethod()->create()->user);

        $payment = ChargeTrip::make()->handle($trip)->refresh();

        $this->assertSame(LedgerEntryStatus::Pending, $payment->status);
        $this->assertNull($payment->provider_reference);
        $this->assertNull($payment->failure_code);
        $this->assertNull($payment->settled_at);
    }

    /**
     * Someone detached the rider's last card in the provider's dashboard during the trip.
     */
    #[Test]
    public function a_rider_with_no_default_payment_method_gets_a_failed_payment_and_no_provider_call(): void
    {
        $provider = $this->fakePaymentProvider();
        $trip = $this->completedTrip(BillingProfile::factory()->create()->user);

        $payment = ChargeTrip::make()->handle($trip)->refresh();

        $this->assertSame(LedgerEntryStatus::Failed, $payment->status);
        $this->assertSame('no_payment_method', $payment->failure_code);
        $this->assertNull($payment->payment_method_id);
        $this->assertSame('3719', $payment->amount->getAmount());
        $this->assertSame('2027-03-10 10:00:00', $payment->settled_at->toDateTimeString());
        $this->assertSame(0, $provider->payments()->callCount());
    }

    #[Test]
    public function a_rider_with_no_billing_profile_gets_one_and_a_failed_payment(): void
    {
        $this->fakePaymentProvider();
        $rider = User::factory()->create();

        $payment = ChargeTrip::make()->handle($this->completedTrip($rider));

        $this->assertSame($rider->id, $payment->billingProfile->user_id);
        $this->assertSame(LedgerEntryStatus::Failed, $payment->status);
        $this->assertSame('no_payment_method', $payment->failure_code);
    }

    /**
     * The money moved at the first call, and its answer was lost. The retry sends the same key, so the
     * provider answers for the first call.
     */
    #[Test]
    public function a_retry_of_a_pending_payment_calls_the_provider_again_and_moves_money_once(): void
    {
        $provider = $this->fakePaymentProvider();
        $provider->payments()->timesOut();
        $trip = $this->completedTrip(BillingProfile::factory()->withDefaultPaymentMethod()->create()->user);
        ChargeTrip::make()->handle($trip);

        $payment = ChargeTrip::make()->handle($trip->fresh());

        $this->assertSame(LedgerEntryStatus::Succeeded, $payment->refresh()->status);
        $this->assertSame(1, LedgerEntry::query()->count());
        $this->assertSame(2, $provider->payments()->callCount());
        $this->assertCount(1, $provider->payments()->moved());
    }

    #[Test]
    public function a_retry_of_a_succeeded_payment_calls_nothing(): void
    {
        $provider = $this->fakePaymentProvider();
        $trip = $this->completedTrip(BillingProfile::factory()->withDefaultPaymentMethod()->create()->user);
        $reference = ChargeTrip::make()->handle($trip)->provider_reference;

        $payment = ChargeTrip::make()->handle($trip->fresh());

        $this->assertSame(1, LedgerEntry::query()->count());
        $this->assertSame(1, $provider->payments()->callCount());
        $this->assertSame($reference, $payment->refresh()->provider_reference);
    }

    #[Test]
    public function a_retry_of_a_failed_payment_calls_nothing(): void
    {
        $provider = $this->fakePaymentProvider();
        $failed = LedgerEntry::factory()->failed('insufficient_funds')->create();

        $payment = ChargeTrip::make()->handle(Trip::query()->findOrFail($failed->trip_id));

        $this->assertModelIs($failed, $payment);
        $this->assertSame(1, LedgerEntry::query()->count());
        $this->assertSame(0, $provider->payments()->callCount());
        $this->assertSame(LedgerEntryStatus::Failed, $payment->refresh()->status);
    }

    /**
     * The loaded payment still says pending; another retry settled the row since.
     */
    #[Test]
    public function a_payment_settled_after_it_was_loaded_keeps_its_first_result(): void
    {
        $this->fakePaymentProvider();
        $pending = LedgerEntry::factory()->create();
        $trip = Trip::query()->findOrFail($pending->trip_id)->load('latestPayment');
        LedgerEntry::query()->whereKey($pending->id)->update([
            'status' => LedgerEntryStatus::Failed,
            'failure_code' => 'insufficient_funds',
            'settled_at' => '2027-03-10 09:59:00',
        ]);

        $payment = ChargeTrip::make()->handle($trip)->refresh();

        $this->assertSame(LedgerEntryStatus::Failed, $payment->status);
        $this->assertSame('insufficient_funds', $payment->failure_code);
        $this->assertSame('2027-03-10 09:59:00', $payment->settled_at->toDateTimeString());
    }

    /**
     * The loaded trip has no payment; a parallel call wrote it since.
     */
    #[Test]
    public function a_second_first_payment_of_the_trip_is_refused_by_the_unique_index(): void
    {
        $this->fakePaymentProvider();
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create();
        $trip = $this->completedTrip($profile->user)->load('latestPayment');
        LedgerEntry::factory()->for($profile)->create(['trip_id' => $trip->id, 'idempotency_key' => "trip-{$trip->id}-payment-1"]);

        $this->expectException(UniqueConstraintViolationException::class);

        ChargeTrip::make()->handle($trip);
    }

    private function completedTrip(User $rider): Trip
    {
        return Trip::factory()->for($rider, 'rider')->completed()->create([
            'currency' => 'AED',
            'final_fare' => Money::fromInt(3719, new Currency('AED')),
        ]);
    }
}
