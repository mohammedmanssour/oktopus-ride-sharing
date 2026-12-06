<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The rider tried to remove their default payment method. A rider who has added a payment method always
 * keeps one (open point 11), so they choose another default first.
 */
class DefaultPaymentMethodRemovalException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('Choose another default payment method first.');
    }
}
