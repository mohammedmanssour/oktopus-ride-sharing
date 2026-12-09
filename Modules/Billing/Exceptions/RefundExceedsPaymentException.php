<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * A refund was asked for more than the payment has left: its amount minus its refunds.
 */
class RefundExceedsPaymentException extends HTTPException
{
    public int $status = 422;

    public function __construct()
    {
        parent::__construct('The refund is more than the amount left of the payment.');
    }
}
