<?php

namespace Modules\Billing\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Users\Models\User;

/**
 * Makes a billing profile with no card, as the fake provider leaves it: no Stripe customer.
 *
 * @extends Factory<BillingProfile>
 */
class BillingProfileFactory extends Factory
{
    protected $model = BillingProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
        ];
    }

    /**
     * A profile with one saved card, which is its default.
     */
    public function withDefaultPaymentMethod(): static
    {
        return $this->afterCreating(function (BillingProfile $profile): void {
            $paymentMethod = PaymentMethod::factory()->for($profile)->create();

            $profile->default_payment_method_id = $paymentMethod->id;
            $profile->pm_type = $paymentMethod->brand;
            $profile->pm_last_four = $paymentMethod->last4;
            $profile->save();
        });
    }
}
