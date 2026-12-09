<?php

namespace Modules\Billing\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Arr;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookReceived;
use Modules\Billing\Actions\RecordDetachedPaymentMethod;
use Modules\Billing\Actions\SavePaymentMethod;
use Modules\Billing\Data\PaymentMethodData;
use Modules\Billing\Models\BillingProfile;

/**
 * Keeps riders' saved cards in step with Stripe, from the webhooks that reach Cashier's `/stripe/webhook`
 * route (which checks the signature). Other event types are left to Cashier.
 *
 * It is queued: Stripe gets its answer at once, and the event is processed in the background. When an Action
 * throws, the job runs again.
 *
 * Both Actions are safe to run twice, so a second delivery of the same event changes nothing.
 */
class SyncStripePaymentMethods implements ShouldQueue
{
    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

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
