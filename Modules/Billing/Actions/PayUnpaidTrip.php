<?php

namespace Modules\Billing\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\TripPaidException;
use Modules\Billing\Exceptions\TripPaymentRefusedException;
use Modules\Billing\Models\PaymentMethod;
use Modules\Trips\Models\Trip;
use Modules\Trips\Support\TripMoveGuard;
use Modules\Users\Models\User;

/**
 * The rider pays what their completed trip still owes, with a payment method they choose (ChargeTrip). It
 * returns the trip only when the trip is fully paid.
 *
 * A user who is not the trip's rider gets the same not-found error as a missing trip.
 *
 * The trip row is locked while the payment is written, so two parallel requests write one payment: the second
 * request finds the pending payment of the first, and sends it again with the same idempotency key. The
 * provider gets the payment after the commit.
 */
class PayUnpaidTrip
{
    use AsFake,
        AsObject;

    /**
     * @throws ModelNotFoundException<Trip>
     * @throws TripPaidException when the trip has no final fare, or is fully paid
     * @throws TripPaymentRefusedException when the provider refused the payment: the payment is failed
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the payment stays pending
     */
    public function handle(User $rider, Trip $trip, PaymentMethod $paymentMethod): Trip
    {
        TripMoveGuard::ensureTripRider($trip, $rider);

        $payments = DB::transaction(function () use ($trip, $paymentMethod) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);

            if (! $trip->final_fare || $trip->is_fully_paid) {
                throw new TripPaidException;
            }

            return ChargeTrip::make()->handle($trip, $paymentMethod);
        });

        $trip->load('payments');

        if ($trip->is_fully_paid) {
            return $trip;
        }

        if ($payments->hasFailedPayments()) {
            throw new TripPaymentRefusedException;
        }

        throw new PaymentProviderUnavailableException;
    }
}
