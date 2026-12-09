<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Billing\database\factories\RefundFactory;
use Modules\Shared\Casts\Money as MoneyCast;
use Modules\Shared\Support\Money;

/**
 * Money of one payment that went back to the rider.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $currency the payment's currency
 * @property Money $amount
 * @property ?string $provider_reference_id the payment provider's id for the refund, such as Stripe's `re_...`; null until the provider answers
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read Payment $payment
 */
class Refund extends Model
{
    /** @use HasFactory<RefundFactory> */
    use HasFactory;

    /**
     * The currency comes before the amount, so the Money cast checks the amount against it.
     *
     * @var list<string>
     */
    protected $fillable = [
        'payment_id',
        'currency',
        'amount',
        'provider_reference_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class.':currency',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * The key of the refund request to the payment provider. The provider runs a request with the same key
     * once.
     */
    public function idempotencyKey(): string
    {
        return "refund-{$this->id}";
    }

    protected static function newFactory(): RefundFactory
    {
        return RefundFactory::new();
    }
}
