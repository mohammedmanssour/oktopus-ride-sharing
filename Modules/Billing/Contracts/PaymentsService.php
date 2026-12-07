<?php

namespace Modules\Billing\Contracts;

use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Shared\Support\Money;

/**
 * Payments at the payment provider. Each method takes the billing profile, so the service holds no rider
 * between calls.
 */
interface PaymentsService
{
    /**
     * Takes the amount from the card, while the rider is not there to approve it. One attempt, with the
     * provider timeout.
     *
     * The request carries the idempotency key: the provider runs a request with the same key once, so a
     * second call with the same key moves no more money.
     *
     * @return string the provider's reference for the payment; the money moved
     *
     * @throws PaymentRefusedException on a clear refusal: a card error, or a payment the rider must approve
     * @throws PaymentProviderUnavailableException on a timeout, a connection error or any other failure, and
     *                                             when the provider gave no final answer: the money may have moved
     */
    public function pay(BillingProfile $profile, PaymentMethod $paymentMethod, Money $amount, string $idempotencyKey): string;
}
