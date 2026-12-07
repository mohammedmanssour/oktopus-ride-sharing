<?php

namespace Modules\Billing\Exceptions;

use RuntimeException;

/**
 * The payment provider gave a clear refusal: a card error, or a payment the rider must approve. No money moved.
 */
class PaymentRefusedException extends RuntimeException
{
    /**
     * @param  string  $failureCode  the provider's code for the refusal, such as `insufficient_funds`
     * @param  ?string  $providerReference  the provider's reference for the payment, when it gave one
     */
    public function __construct(public readonly string $failureCode, public readonly ?string $providerReference = null)
    {
        parent::__construct("The payment provider refused the payment: {$failureCode}.");
    }
}
