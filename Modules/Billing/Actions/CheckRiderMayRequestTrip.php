<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Models\User;

/**
 * The one question Billing answers for Trips: may this rider request a trip? For now, yes when the rider has
 * a default payment method. Step 22 adds "and no unpaid trip".
 */
class CheckRiderMayRequestTrip
{
    use AsFake,
        AsObject;

    public function handle(User $rider): bool
    {
        return $rider->hasDefaultPaymentMethod();
    }
}
