<?php

namespace Modules\Billing\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Billing\Enums\LedgerEntryStatus;
use Modules\Billing\Enums\LedgerEntryType;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\LedgerEntry;
use Modules\Billing\Models\PaymentMethod;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Money\Currency;

/**
 * Makes a pending payment of a completed trip of the profile's rider, from a card of the entry's billing profile.
 *
 * @extends Factory<LedgerEntry>
 */
class LedgerEntryFactory extends Factory
{
    protected $model = LedgerEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'billing_profile_id' => BillingProfile::factory(),
            'trip_id' => fn (array $attributes): int => Trip::factory()->completed()->create([
                'rider_id' => BillingProfile::query()->whereKey($attributes['billing_profile_id'])->value('user_id'),
            ])->id,
            'payment_method_id' => fn (array $attributes): int => PaymentMethod::factory()->create(['billing_profile_id' => $attributes['billing_profile_id']])->id,
            'type' => LedgerEntryType::Payment,
            'status' => LedgerEntryStatus::Pending,
            'currency' => 'AED',
            'amount' => fn (array $attributes): Money => Money::fromInt(fake()->numberBetween(1000, 5000), new Currency($attributes['currency'])),
            'idempotency_key' => fn (): string => 'test-'.Str::random(24),
        ];
    }

    /**
     * The money moved.
     */
    public function succeeded(): static
    {
        return $this->state([
            'status' => LedgerEntryStatus::Succeeded,
            'provider_reference' => 'pi_'.Str::random(24),
            'settled_at' => now(),
        ]);
    }

    /**
     * The payment provider refused.
     */
    public function failed(string $failureCode = 'card_declined'): static
    {
        return $this->state([
            'status' => LedgerEntryStatus::Failed,
            'failure_code' => $failureCode,
            'settled_at' => now(),
        ]);
    }
}
