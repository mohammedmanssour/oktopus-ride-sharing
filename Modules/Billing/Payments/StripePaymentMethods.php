<?php

namespace Modules\Billing\Payments;

use Laravel\Cashier\Cashier;
use Modules\Billing\Contracts\PaymentMethodsService;
use Modules\Billing\Data\PaymentMethodSetupData;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;

/**
 * Riders' cards at Stripe. A card is added through a SetupIntent: the user app sends the card straight to
 * Stripe, and Stripe's `payment_method.attached` webhook tells the app about it.
 */
class StripePaymentMethods implements PaymentMethodsService
{
    /**
     * The SetupIntent is for later charges without the rider present: holds when a driver accepts, and
     * captures at completion. So Stripe runs 3-D Secure now, when the bank asks for it.
     */
    public function startSetup(BillingProfile $profile): PaymentMethodSetupData
    {
        try {
            $setupIntent = $profile->createSetupIntent([
                'payment_method_types' => ['card'],
                'usage' => 'off_session',
            ]);
        } catch (ApiErrorException $exception) {
            throw new PaymentProviderUnavailableException($exception);
        }

        return PaymentMethodSetupData::fromArray(['client_secret' => $setupIntent->client_secret]);
    }

    public function makeDefault(BillingProfile $profile, PaymentMethod $paymentMethod): void
    {
        try {
            $profile->updateDefaultPaymentMethod($paymentMethod->provider_reference);
        } catch (ApiErrorException $exception) {
            throw new PaymentProviderUnavailableException($exception);
        }
    }

    /**
     * Calls the Stripe client directly, not Cashier's `deletePaymentMethod()`: Cashier makes two more calls
     * to clear `pm_type` for a default card, and a default card is never detached here.
     */
    public function detach(BillingProfile $profile, PaymentMethod $paymentMethod): void
    {
        try {
            Cashier::stripe()->paymentMethods->detach($paymentMethod->provider_reference);
        } catch (InvalidRequestException $exception) {
            if ($exception->getStripeCode() !== 'resource_missing') {
                throw new PaymentProviderUnavailableException($exception);
            }
        } catch (ApiErrorException $exception) {
            throw new PaymentProviderUnavailableException($exception);
        }
    }
}
