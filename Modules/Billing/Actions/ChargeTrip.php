<?php

namespace Modules\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Collections\PaymentsCollection;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\TripOwesNothingException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentMethod;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;

/**
 * The rider pays what a completed trip still owes: its final fare minus its succeeded payments.
 *
 * The authorized payment of the trip pays first, from the money the provider reserved at the match:
 *
 * - The final fare is less than the authorized amount: the amount of the payment goes down to the final
 *   fare, and the provider frees the rest.
 * - The final fare is more: the authorized payment pays its amount, and a second payment pays the rest. The
 *   provider cannot take more than it authorized.
 *
 * A new payment is on the given payment method, or on the rider's default payment method at this moment. It
 * is written first, as pending.
 * Then CollectPayment sends each payment to the payment provider and writes the answer on it. Inside a
 * database transaction that waits for the commit, because a rollback cannot undo money that moved. No error
 * of the provider is thrown: the trip is complete, paid or not.
 *
 * It is also the retry: a pending or authorized payment goes to the provider again with the same
 * idempotency key, so the money moves once, and the trip gets no new payment for that amount.
 */
class ChargeTrip
{
    use AsFake,
        AsObject;

    /**
     * @param  ?PaymentMethod  $paymentMethod  the card of a new payment; without it, the rider's default payment method
     * @return PaymentsCollection the payments that went to the provider
     *
     * @throws TripOwesNothingException when the trip has no final fare, or is fully paid
     * @throws PaymentMethodRequiredException when a new payment is necessary, no payment method is given and the rider has no default payment method; a payment that waited still goes to the provider
     */
    public function handle(Trip $trip, ?PaymentMethod $paymentMethod = null): PaymentsCollection
    {
        if (! $trip->final_fare || $trip->is_fully_paid) {
            throw new TripOwesNothingException($trip);
        }

        $owed = $trip->final_fare->subtract($trip->getPaidAmount());
        $payments = new PaymentsCollection;

        if ($waiting = $trip->payments->pendingCollection()->first()) {
            $payments->push($this->charge($this->limitAmountTo($waiting, $owed)));
            $owed = $owed->subtract($waiting->amount);
        }

        if ($owed->isPositive()) {
            $payments->push($this->charge($this->writeThePayment($trip, $owed, $paymentMethod)));
        }

        return $payments;
    }

    /**
     * Sends the payment to the provider, after the commit when a database transaction is open.
     */
    private function charge(Payment $payment): Payment
    {
        DB::afterCommit(fn () => $payment->charge());

        return $payment;
    }

    /**
     * An authorized payment takes no more than the trip owes. No other amount changes.
     */
    private function limitAmountTo(Payment $payment, Money $owed): Payment
    {
        if ($payment->status === PaymentStatus::Authorized && $payment->amount->greaterThan($owed)) {
            $payment->update(['amount' => $owed]);
        }

        return $payment;
    }

    /**
     * @throws PaymentMethodRequiredException when no payment method is given, and the rider has no billing profile or no default payment method
     */
    private function writeThePayment(Trip $trip, Money $amount, ?PaymentMethod $paymentMethod): Payment
    {
        $paymentMethod ??= $trip->rider->billingProfile?->defaultPaymentMethod;

        if (! $paymentMethod) {
            throw new PaymentMethodRequiredException;
        }

        return $trip->payments()->create([
            'billing_profile_id' => $paymentMethod->billing_profile_id,
            'payment_method_id' => $paymentMethod->id,
            'currency' => $trip->currency,
            'amount' => $amount,
            'status' => PaymentStatus::Pending,
        ]);
    }
}
