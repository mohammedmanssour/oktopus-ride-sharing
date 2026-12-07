<?php

namespace Modules\Billing\Payments;

use Laravel\Cashier\Cashier;
use Modules\Billing\Contracts\PaymentsService;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Shared\Support\Money;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;
use Stripe\PaymentIntent;

/**
 * Payments at Stripe: one PaymentIntent, confirmed at once and off-session, because the rider is not in the
 * user app when the trip completes. The idempotency key goes in Stripe's `Idempotency-Key` header.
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

    public function pay(BillingProfile $profile, PaymentMethod $paymentMethod, Money $amount, string $idempotencyKey): string
    {
        try {
            $intent = Cashier::stripe()->paymentIntents->create([
                'amount' => (int) $amount->getAmount(),
                'currency' => strtolower($amount->getCurrency()->getCode()),
                'customer' => $profile->stripe_id,
                'payment_method' => $paymentMethod->provider_reference,
                'payment_method_types' => ['card'],
                'off_session' => true,
                'confirm' => true,
            ], ['idempotency_key' => $idempotencyKey]);
        } catch (CardException $exception) {
            throw $this->refusal($exception);
        } catch (ApiErrorException $exception) {
            throw new PaymentProviderUnavailableException($exception);
        }

        return match ($intent->status) {
            PaymentIntent::STATUS_SUCCEEDED => $intent->id,
            PaymentIntent::STATUS_REQUIRES_ACTION => throw $this->cancelled($intent->id, self::AuthenticationRequired),
            default => throw new PaymentProviderUnavailableException,
        };
    }

    /**
     * A card error: the decline code when Stripe gives one (`insufficient_funds`), or the error code
     * (`card_declined`, `expired_card`). A payment the rider must approve leaves a PaymentIntent that waits
     * for a new card; nobody gives it one, so it is cancelled.
     */
    private function refusal(CardException $exception): PaymentRefusedException
    {
        $code = $exception->getDeclineCode() ?: $exception->getStripeCode() ?: 'card_declined';
        $intentId = $exception->getError()?->payment_intent?->id;

        if ($code === self::AuthenticationRequired && $intentId) {
            return $this->cancelled($intentId, $code);
        }

        return new PaymentRefusedException($code, $intentId);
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
