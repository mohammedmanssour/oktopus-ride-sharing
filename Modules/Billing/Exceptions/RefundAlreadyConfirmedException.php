<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;

/**
 * A refund the payment provider already accepted was sent again. Only a refund with no answer is sent again.
 */
class RefundAlreadyConfirmedException extends HTTPException
{
    public int $status = 409;

    public function __construct()
    {
        parent::__construct('The payment provider already accepted this refund.');
    }
}
