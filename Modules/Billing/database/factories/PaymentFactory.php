<?php

namespace Modules\Billing\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentMethod;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Money\Currency;

/**
 * Makes a pending payment of a trip, in the trip's currency, from a card of the payment's billing profile.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * The currency comes before the amount, so the Money cast checks the amount against it.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'billing_profile_id' => BillingProfile::factory(),
            'payment_method_id' => fn (array $attributes): PaymentMethodFactory => PaymentMethod::factory()->state(['billing_profile_id' => $attributes['billing_profile_id']]),
            'currency' => fn (array $attributes): string => Trip::query()->whereKey($attributes['trip_id'])->value('currency'),
            'amount' => fn (array $attributes): Money => Money::fromInt(fake()->numberBetween(1000, 5000), new Currency($attributes['currency'])),
            'status' => PaymentStatus::Pending,
            'provider_reference_id' => null,
        ];
    }

    public function authorized(): static
    {
        return $this->answered(PaymentStatus::Authorized);
    }

    public function succeeded(): static
    {
        return $this->answered(PaymentStatus::Succeeded);
    }

    public function released(): static
    {
        return $this->answered(PaymentStatus::Released);
    }

    public function failed(): static
    {
        return $this->state(['status' => PaymentStatus::Failed]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => PaymentStatus::Cancelled]);
    }

    /**
     * A payment the provider answered: it has the provider's id.
     */
    private function answered(PaymentStatus $status): static
    {
        return $this->state(['status' => $status, 'provider_reference_id' => fn (): string => 'pi_'.Str::random(24)]);
    }
}
