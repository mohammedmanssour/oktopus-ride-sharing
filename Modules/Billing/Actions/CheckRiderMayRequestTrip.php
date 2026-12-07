<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Trips\Exceptions\PaymentMethodRequiredException;
use Modules\Trips\Exceptions\UnpaidTripException;
use Modules\Users\Models\User;

/**
 * The one question Billing answers for Trips: may this rider request a trip? Yes when the rider has no unpaid
 * trip and has a default payment method. The unpaid trip is checked first.
 */
class CheckRiderMayRequestTrip
{
    use AsFake,
        AsObject;

    /**
     * @return true when the rider may request a trip
     *
     * @throws UnpaidTripException
     * @throws PaymentMethodRequiredException
     * @throws PaymentProviderUnavailableException when the rider has no billing profile and the provider fails
     */
    public function handle(User $rider): true
    {
        if ($rider->hasUnpaidTrip()) {
            throw new UnpaidTripException;
        }

        if (! $rider->hasDefaultPaymentMethod()) {
            throw new PaymentMethodRequiredException;
        }

        return true;
    }
}
