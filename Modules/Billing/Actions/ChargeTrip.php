<?php

namespace Modules\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Trips\Models\Trip;

/**
 * The rider pays what a completed trip still owes: its final fare minus its succeeded payments, from the
 * rider's default payment method at this moment.
 *
 * The payment is written first, as pending. Then CollectPayment sends it to the payment provider and writes
 * the answer on it. Inside a database transaction that waits for the commit, because a rollback cannot undo
 * money that moved. No error of the provider is thrown: the trip is complete, paid or not.
 *
 * It is also the retry: a trip with a pending payment writes no new one, and the same payment goes to the
 * provider again with the same idempotency key, so the money moves once.
 */
class ChargeTrip
{
    use AsFake,
        AsObject;

    /**
     * @return ?Payment the payment that went to the provider; null when the trip owes nothing, or the rider has no default payment method
     */
    public function handle(Trip $trip): ?Payment
    {
        $payment = $trip->payments->pending()->first() ?? $this->writeThePayment($trip);

        if (! $payment) {
            return null;
        }

        DB::afterCommit(fn () => CollectPayment::make()->handle($payment));

        return $payment;
    }

    private function writeThePayment(Trip $trip): ?Payment
    {
        $billingProfile = $trip->rider->billingProfile;

        if ($trip->is_fully_paid || ! $trip->final_fare || ! $billingProfile?->defaultPaymentMethod) {
            return null;
        }

        return $trip->payments()->create([
            'billing_profile_id' => $billingProfile->id,
            'payment_method_id' => $billingProfile->default_payment_method_id,
            'currency' => $trip->currency,
            'amount' => $trip->final_fare->subtract($trip->getPaidAmount()),
            'status' => PaymentStatus::Pending,
        ]);
    }
}
