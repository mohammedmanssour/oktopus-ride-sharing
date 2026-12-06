<?php

namespace Modules\Billing\Listeners;

use Illuminate\Support\Arr;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookReceived;
use Modules\Billing\Actions\RecordDetachedPaymentMethod;
use Modules\Billing\Actions\SavePaymentMethod;
use Modules\Billing\Data\PaymentMethodData;
use Modules\Billing\Models\BillingProfile;

/**
 * Keeps riders' saved cards in step with Stripe, from the webhooks that reach Cashier's `/stripe/webhook`
 * route (which checks the signature). It runs in the request: when an Action throws, Stripe gets a 5xx and
 * sends the event again, and both Actions are safe to run twice. Other event types are left to Cashier.
 */
class SyncStripePaymentMethods
{
    public function handle(WebhookReceived $event): void
    {
        $paymentMethod = Arr::get($event->payload, 'data.object', []);

        match (Arr::get($event->payload, 'type')) {
            'payment_method.attached' => $this->saveAttached($paymentMethod),
            'payment_method.detached' => RecordDetachedPaymentMethod::make()->handle($paymentMethod['id']),
            default => null,
        };
    }

    /**
     * An unknown customer, or a payment method that is not a card, is ignored.
     *
     * @param  array<string, mixed>  $paymentMethod
     */
    private function saveAttached(array $paymentMethod): void
    {
        $profile = Cashier::findBillable(Arr::get($paymentMethod, 'customer'));

        if (! $profile instanceof BillingProfile || Arr::get($paymentMethod, 'type') !== 'card') {
            return;
        }

        SavePaymentMethod::make()->handle($profile, PaymentMethodData::fromArray([
            'provider_reference' => $paymentMethod['id'],
            'brand' => Arr::get($paymentMethod, 'card.brand'),
            'last4' => Arr::get($paymentMethod, 'card.last4'),
            'exp_month' => Arr::get($paymentMethod, 'card.exp_month'),
            'exp_year' => Arr::get($paymentMethod, 'card.exp_year'),
        ]));
    }
}
