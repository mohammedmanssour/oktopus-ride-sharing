<?php

namespace Modules\Billing\Exceptions;

use Modules\Shared\Exceptions\HTTPException;
use Throwable;

/**
 * The payment provider failed or did not answer in time. Nothing changed in the app.
 */
class PaymentProviderUnavailableException extends HTTPException
{
    public int $status = 503;

    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('The payment provider is unavailable.', previous: $previous);
    }
}
