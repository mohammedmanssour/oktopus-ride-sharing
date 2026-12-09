<?php

namespace Modules\Billing\Contracts;

use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;

/**
 * Payments at the payment provider. Each method takes the payment row: its billing profile, its card and its
 * amount say what to ask. A refund takes the refund row: its payment and its amount. The service changes no
 * row: the caller writes the answer on the payment or the refund.
 *
 * Every request carries the payment's idempotency key for that request. The provider runs a request with
 * the same key once, so a second call for the same payment moves no more money.
 *
 * The rider is not there to approve anything. A request the rider must approve is a refusal.
 */
interface PaymentsService
{
    /**
     * Reserves the payment's amount on the card and takes nothing.
     *
     * @return string the provider's id for the payment; the amount is reserved
     *
     * @throws PaymentRefusedException on a clear refusal: a card error, or a request the rider must approve
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the amount may be reserved
     */
    public function authorize(Payment $payment): string;

    /**
     * Takes the payment's amount. For an authorized payment, it takes the amount from the authorization, and
     * the provider frees the rest. For any other payment, it takes the amount from the card at once.
     *
     * @return string the provider's id for the payment; the money moved
     *
     * @throws PaymentRefusedException on a clear refusal: a card error, a request the rider must approve, or an authorization the provider dropped
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the money may have moved
     */
    public function pay(Payment $payment): string;

    /**
     * Gives an authorized amount back to the rider.
     *
     * @throws PaymentRefusedException on a clear refusal: the payment is paid, or the provider already dropped it
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the authorization may be cancelled
     */
    public function release(Payment $payment): void;

    /**
     * Gives the refund's amount of its payment back to the rider. The request carries the refund's
     * idempotency key.
     *
     * @return string the provider's id for the refund; the provider accepted it
     *
     * @throws PaymentRefusedException on a clear refusal: the payment has no money left to give back, or it is disputed
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the money may have moved
     */
    public function refund(Refund $refund): string;
}
