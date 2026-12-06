<?php

namespace Modules\Billing\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;

/**
 * Makes a saved card. It is not the default: the profile's default is set apart.
 *
 * @extends Factory<PaymentMethod>
 */
class PaymentMethodFactory extends Factory
{
    protected $model = PaymentMethod::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'billing_profile_id' => BillingProfile::factory(),
            'provider_reference' => 'pm_'.Str::random(24),
            'brand' => fake()->randomElement(['visa', 'mastercard', 'amex']),
            'last4' => fake()->numerify('####'),
            'exp_month' => fake()->numberBetween(1, 12),
            'exp_year' => (int) now()->addYears(fake()->numberBetween(1, 5))->format('Y'),
        ];
    }
}
