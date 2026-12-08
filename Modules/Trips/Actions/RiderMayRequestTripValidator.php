<?php

namespace Modules\Trips\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\PaymentMethodRequiredException;
use Modules\Billing\Exceptions\UnpaidTripException;
use Modules\Trips\Exceptions\OpenTripAsDriverException;
use Modules\Trips\Exceptions\OpenTripExistsException;
use Modules\Users\Models\User;

/**
 * May this rider request a trip? Yes when the rider has no open trip, drives no open trip (open point 17),
 * has a default payment method, and has no completed trip that is not fully paid. Each "no" throws its own
 * exception, in that order, so the rider reads the reason.
 */
class RiderMayRequestTripValidator
{
    use AsFake,
        AsObject;

    /**
     * @throws OpenTripExistsException
     * @throws OpenTripAsDriverException
     * @throws PaymentMethodRequiredException
     * @throws UnpaidTripException
     */
    public function handle(User $rider): void
    {
        if ($rider->hasOpenTrip()) {
            throw new OpenTripExistsException;
        }

        if ($rider->hasOpenTripAsADriver()) {
            throw new OpenTripAsDriverException;
        }

        if (! $rider->hasDefaultPaymentMethod()) {
            throw new PaymentMethodRequiredException;
        }

        if ($rider->hasUnpaidTrips()) {
            throw new UnpaidTripException;
        }
    }
}
