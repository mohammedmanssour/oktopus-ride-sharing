<?php

namespace Modules\Billing\Payments;

use Laravel\Cashier\Cashier;
use Modules\Billing\Contracts\PaymentsService;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Stripe\ErrorObject;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;
use Stripe\PaymentIntent;
use Stripe\Refund as StripeRefund;

/**
 * Payments at Stripe: one PaymentIntent for each payment, confirmed at once and off-session, because the
 * rider is not in the user app when a driver accepts or when the trip completes. An authorization is a
 * PaymentIntent with manual capture; the payment of an authorized payment captures it, and the release
 * cancels it. A refund is one Stripe Refund of the PaymentIntent. The idempotency key goes in Stripe's `Idempotency-Key` header.
 *
 * It calls the Stripe client directly, not Cashier's `charge()`: Cashier turns a payment that needs an
 * action into an exception with no failure code, and takes no clear place for the key.
 */
class StripePayments implements PaymentsService
{
    /**
     * The failure code of a payment the rider must approve (3-D Secure). Stripe uses the same code when it
     * refuses an off-session payment for that reason.
     */
    public const string AuthenticationRequired = 'authentication_required';

    /**
     * Stripe's error codes for a PaymentIntent that can no longer be captured or cancelled: it is cancelled,
     * captured, or its authorization is older than Stripe keeps one. The answer is final, so it is a clear
     * refusal.
     *
     * @var list<string>
     */
    private const array AuthorizationIsGone = ['payment_intent_unexpected_state', 'charge_expired_for_capture'];

    /**
     * Stripe's error codes for a refund it will never make: the payment has no money left to give back, or
     * it is disputed. The answer is final, so it is a clear refusal.
     *
     * @var list<string>
     */
    private const array RefundIsImpossible = [
        ErrorObject::CODE_AMOUNT_TOO_LARGE,
        ErrorObject::CODE_CHARGE_ALREADY_REFUNDED,
        ErrorObject::CODE_CHARGE_DISPUTED,
        ErrorObject::CODE_CHARGE_NOT_REFUNDABLE,
        ErrorObject::CODE_REFUND_DISPUTED_PAYMENT,
    ];

    public function authorize(Payment $payment): string
    {
        return $this->createPaymentIntent($payment, 'authorize', PaymentIntent::CAPTURE_METHOD_MANUAL, PaymentIntent::STATUS_REQUIRES_CAPTURE);
    }

    public function pay(Payment $payment): string
    {
        if ($payment->status === PaymentStatus::Authorized) {
            return $this->capture($payment);
        }

        return $this->createPaymentIntent($payment, 'pay', null, PaymentIntent::STATUS_SUCCEEDED);
    }

    public function release(Payment $payment): void
    {
        try {
            $intent = Cashier::stripe()->paymentIntents->cancel($payment->provider_reference_id, [], [
                'idempotency_key' => $payment->idempotencyKey('release'),
            ]);
        } catch (ApiErrorException $exception) {
            throw $this->refusedWhenTheAuthorizationIsGone($exception, $payment);
        }

        if ($intent->status !== PaymentIntent::STATUS_CANCELED) {
            throw new PaymentProviderUnavailableException;
        }
    }

    /**
     * One Stripe Refund of the payment's PaymentIntent. A refund that Stripe accepted is succeeded or pending:
     * a pending refund is on its way to the card.
     */
    public function refund(Refund $refund): string
    {
        $payment = $refund->payment;

        try {
            $stripeRefund = Cashier::stripe()->refunds->create([
                'payment_intent' => $payment->provider_reference_id,
                'amount' => (int) $refund->amount->getAmount(),
            ], ['idempotency_key' => $refund->idempotencyKey()]);
        } catch (ApiErrorException $exception) {
            throw in_array($exception->getStripeCode(), self::RefundIsImpossible, true)
                ? new PaymentRefusedException($exception->getStripeCode(), $payment->provider_reference_id)
                : new PaymentProviderUnavailableException($exception);
        }

        return match ($stripeRefund->status) {
            StripeRefund::STATUS_SUCCEEDED, StripeRefund::STATUS_PENDING => $stripeRefund->id,
            StripeRefund::STATUS_FAILED, StripeRefund::STATUS_CANCELED => throw new PaymentRefusedException($stripeRefund->failure_reason ?? $stripeRefund->status, $stripeRefund->id),
            default => throw new PaymentProviderUnavailableException,
        };
    }

    /**
     * Takes the payment's amount from its authorization. Stripe frees the rest.
     *
     * @throws PaymentRefusedException
     * @throws PaymentProviderUnavailableException
     */
    private function capture(Payment $payment): string
    {
        try {
            $intent = Cashier::stripe()->paymentIntents->capture($payment->provider_reference_id, [
                'amount_to_capture' => (int) $payment->amount->getAmount(),
            ], ['idempotency_key' => $payment->idempotencyKey('pay')]);
        } catch (CardException $exception) {
            throw new PaymentRefusedException($this->failureCode($exception), $payment->provider_reference_id);
        } catch (ApiErrorException $exception) {
            throw $this->refusedWhenTheAuthorizationIsGone($exception, $payment);
        }

        return $intent->status === PaymentIntent::STATUS_SUCCEEDED
            ? $intent->id
            : throw new PaymentProviderUnavailableException;
    }

    /**
     * One PaymentIntent, confirmed at once and off-session.
     *
     * @param  string  $request  the request's name in the idempotency key
     * @param  ?string  $captureMethod  `manual` for an authorization; null for a payment, which Stripe captures at once
     * @param  string  $doneStatus  the status of a PaymentIntent that did its work
     *
     * @throws PaymentRefusedException
     * @throws PaymentProviderUnavailableException
     */
    private function createPaymentIntent(Payment $payment, string $request, ?string $captureMethod, string $doneStatus): string
    {
        $params = [
            'amount' => (int) $payment->amount->getAmount(),
            'currency' => strtolower($payment->currency),
            'customer' => $payment->billingProfile->stripe_id,
            'payment_method' => $payment->paymentMethod->provider_reference,
            'payment_method_types' => ['card'],
            'off_session' => true,
            'confirm' => true,
        ];

        if ($captureMethod) {
            $params['capture_method'] = $captureMethod;
        }

        try {
            $intent = Cashier::stripe()->paymentIntents->create($params, ['idempotency_key' => $payment->idempotencyKey($request)]);
        } catch (CardException $exception) {
            throw $this->refusal($exception);
        } catch (ApiErrorException $exception) {
            throw new PaymentProviderUnavailableException($exception);
        }

        return match ($intent->status) {
            $doneStatus => $intent->id,
            PaymentIntent::STATUS_REQUIRES_ACTION => throw $this->cancelled($intent->id, self::AuthenticationRequired),
            default => throw new PaymentProviderUnavailableException,
        };
    }

    /**
     * A capture or a cancel that Stripe cannot do, because the authorization is gone, is a clear refusal.
     * After any other failure the app does not know the result.
     */
    private function refusedWhenTheAuthorizationIsGone(ApiErrorException $exception, Payment $payment): PaymentRefusedException|PaymentProviderUnavailableException
    {
        if (in_array($exception->getStripeCode(), self::AuthorizationIsGone, true)) {
            return new PaymentRefusedException($exception->getStripeCode(), $payment->provider_reference_id);
        }

        return new PaymentProviderUnavailableException($exception);
    }

    /**
     * A card error: the decline code when Stripe gives one (`insufficient_funds`), or the error code
     * (`card_declined`, `expired_card`). A payment the rider must approve leaves a PaymentIntent that waits
     * for a new card; nobody gives it one, so it is cancelled.
     */
    private function refusal(CardException $exception): PaymentRefusedException
    {
        $code = $this->failureCode($exception);
        $intentId = $exception->getError()?->payment_intent?->id;

        if ($code === self::AuthenticationRequired && $intentId) {
            return $this->cancelled($intentId, $code);
        }

        return new PaymentRefusedException($code, $intentId);
    }

    private function failureCode(CardException $exception): string
    {
        return $exception->getDeclineCode() ?: $exception->getStripeCode() ?: 'card_declined';
    }

    /**
     * Cancels the PaymentIntent, so it can never take money later, and gives the refusal. A cancel that
     * fails changes nothing: the PaymentIntent moved no money and nobody finishes it.
     */
    private function cancelled(string $intentId, string $code): PaymentRefusedException
    {
        try {
            Cashier::stripe()->paymentIntents->cancel($intentId);
        } catch (ApiErrorException $exception) {
            report($exception);
        }

        return new PaymentRefusedException($code, $intentId);
    }
}
