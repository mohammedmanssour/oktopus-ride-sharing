<?php

namespace Modules\Billing\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Enums\LedgerEntryStatus;
use Modules\Billing\Enums\LedgerEntryType;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\LedgerEntry;
use Modules\Trips\Models\Trip;

/**
 * The rider pays the final fare of a completed trip (ADR 0010).
 *
 * It writes the ledger entry first: a pending payment of the final fare, from the rider's default payment
 * method at this moment. A rider with no default payment method gets a failed entry, so the ledger shows why
 * the trip is unpaid. The idempotency key is built from the trip, the type and the attempt number, so the same
 * request always has the same key, and the unique index refuses a second entry for it.
 *
 * Then it sends the pending payment to the payment provider and writes the result on the entry. Inside a
 * database transaction the provider call waits for the commit, because a rollback cannot undo money that
 * moved. A clear refusal makes the entry failed. A timeout, a connection error or a provider failure leaves it
 * pending, because the app does not know if the money moved. Any other error of the call is reported and not thrown:
 * the caller's work is already committed.
 *
 * It is also the retry: a trip with a pending payment calls the provider again with the same idempotency key,
 * so the provider moves money once; a payment that is succeeded or failed calls nothing.
 */
class ChargeTrip
{
    use AsFake,
        AsObject;

    /**
     * The first payment of a trip. The route that pays an unpaid trip adds the next attempts.
     */
    private const int FirstAttempt = 1;

    /**
     * @throws UniqueConstraintViolationException when a parallel call wrote this payment first
     */
    public function handle(Trip $trip): LedgerEntry
    {
        $payment = $trip->latestPayment ?? $this->writeThePayment($trip);
        $trip->setRelation('latestPayment', $payment);

        DB::afterCommit(fn () => rescue(fn () => $this->send($payment)));

        return $payment;
    }

    private function writeThePayment(Trip $trip): LedgerEntry
    {
        $profile = $trip->rider->getBillingProfile();
        $hasPaymentMethod = $profile->hasDefaultPaymentMethodId();

        return $trip->ledgerEntries()->create([
            'billing_profile_id' => $profile->id,
            'payment_method_id' => $profile->default_payment_method_id,
            'type' => LedgerEntryType::Payment,
            'status' => $hasPaymentMethod ? LedgerEntryStatus::Pending : LedgerEntryStatus::Failed,
            'currency' => $trip->final_fare->getCurrency()->getCode(),
            'amount' => $trip->final_fare,
            'idempotency_key' => sprintf('trip-%d-%s-%d', $trip->id, LedgerEntryType::Payment->value, self::FirstAttempt),
            'failure_code' => $hasPaymentMethod ? null : LedgerEntry::NoPaymentMethod,
            'settled_at' => $hasPaymentMethod ? null : now(),
        ]);
    }

    private function send(LedgerEntry $payment): void
    {
        if (! $payment->isPending()) {
            return;
        }

        try {
            $providerReference = Billing::payments()->pay($payment->billingProfile, $payment->paymentMethod, $payment->amount, $payment->idempotency_key);
        } catch (PaymentRefusedException $refusal) {
            $payment->settle(LedgerEntryStatus::Failed, $refusal->providerReference, $refusal->failureCode);

            return;
        } catch (PaymentProviderUnavailableException) {
            return;
        }

        $payment->settle(LedgerEntryStatus::Succeeded, $providerReference);
    }
}
