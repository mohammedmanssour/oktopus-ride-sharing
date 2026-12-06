<?php

namespace Modules\Billing\Payments;

use Illuminate\Support\Str;
use Modules\Billing\Actions\SavePaymentMethod;
use Modules\Billing\Contracts\PaymentMethodsService;
use Modules\Billing\Data\PaymentMethodData;
use Modules\Billing\Data\PaymentMethodSetupData;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;

/**
 * Riders' cards with no outside service. The fake has no webhook, so a started setup saves a test card at
 * once, through the same Action as Stripe's `payment_method.attached` webhook: a visa ending in 4242 that
 * expires one year from now.
 *
 * A test sets other display data with returns(), and makes the next call fail with fails().
 */
class FakePaymentMethods implements PaymentMethodsService
{
    private string $brand = 'visa';

    private string $last4 = '4242';

    private ?int $expMonth = null;

    private ?int $expYear = null;

    private bool $fails = false;

    public function startSetup(BillingProfile $profile): PaymentMethodSetupData
    {
        $this->failIfAsked();

        $expiry = now()->addYear();

        SavePaymentMethod::make()->handle($profile, PaymentMethodData::fromArray([
            'provider_reference' => 'pm_fake_'.Str::random(24),
            'brand' => $this->brand,
            'last4' => $this->last4,
            'exp_month' => $this->expMonth ?? (int) $expiry->format('n'),
            'exp_year' => $this->expYear ?? (int) $expiry->format('Y'),
        ]));

        return PaymentMethodSetupData::fromArray(['client_secret' => 'seti_fake_secret_'.Str::random(24)]);
    }

    public function makeDefault(BillingProfile $profile, PaymentMethod $paymentMethod): void
    {
        $this->failIfAsked();

        $profile->pm_type = $paymentMethod->brand;
        $profile->pm_last_four = $paymentMethod->last4;
    }

    public function detach(BillingProfile $profile, PaymentMethod $paymentMethod): void
    {
        $this->failIfAsked();
    }

    /**
     * The display data of the next test card a setup saves.
     */
    public function returns(string $brand, string $last4, int $expMonth, int $expYear): static
    {
        [$this->brand, $this->last4, $this->expMonth, $this->expYear] = [$brand, $last4, $expMonth, $expYear];

        return $this;
    }

    /**
     * The next call fails, as when the provider is down.
     */
    public function fails(): static
    {
        $this->fails = true;

        return $this;
    }

    private function failIfAsked(): void
    {
        if ($this->fails) {
            $this->fails = false;

            throw new PaymentProviderUnavailableException;
        }
    }
}
