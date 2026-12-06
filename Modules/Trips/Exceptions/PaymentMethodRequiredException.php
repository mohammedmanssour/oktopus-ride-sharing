<?php

namespace Modules\Trips\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * Billing says the rider may not request a trip: they have no default payment method.
 */
class PaymentMethodRequiredException extends HTTPException
{
    public int $status = 422;

    public function __construct()
    {
        parent::__construct('Add a payment method before you request a trip.');
    }
}
