<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * The payment provider refused a refund. No money went back, and the refund is deleted.
 */
class RefundRefusedException extends HTTPException
{
    public int $status = 422;

    public function __construct()
    {
        parent::__construct('The payment provider refused the refund.');
    }
}
