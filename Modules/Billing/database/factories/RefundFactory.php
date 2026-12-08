<?php

namespace Modules\Billing\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Modules\Shared\Support\Money;
use Money\Currency;

/**
 * Makes a refund of a succeeded payment, in the payment's currency.
 *
 * @extends Factory<Refund>
 */
class RefundFactory extends Factory
{
    protected $model = Refund::class;

    /**
     * The currency comes before the amount, so the Money cast checks the amount against it.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory()->succeeded(),
            'currency' => fn (array $attributes): string => Payment::query()->whereKey($attributes['payment_id'])->value('currency'),
            'amount' => fn (array $attributes): Money => Money::fromInt(fake()->numberBetween(100, 1000), new Currency($attributes['currency'])),
            'provider_reference_id' => fn (): string => 're_'.Str::random(24),
        ];
    }
}
