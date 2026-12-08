<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\UnpaidTripException;
use Modules\Users\Models\User;

/**
 * The one question Billing answers for Trips: may this rider request a trip? Yes when the rider has a default
 * payment method and no completed trip that is not fully paid. Each "no" throws its own exception, so the
 * rider reads the reason.
 */
class CheckRiderMayRequestTrip
{
    use AsFake,
        AsObject;

    /**
     * @throws PaymentMethodRequiredException
     * @throws UnpaidTripException
     */
    public function handle(User $rider): void
    {
        if (! $rider->hasDefaultPaymentMethod()) {
            throw new PaymentMethodRequiredException;
        }

        if ($rider->hasUnpaidTrips()) {
            throw new UnpaidTripException;
        }
    }
}
