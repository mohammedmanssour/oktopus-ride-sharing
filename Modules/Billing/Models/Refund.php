<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Audit\Contracts\Auditable;
use Modules\Billing\Actions\ConfirmRefund;
use Modules\Billing\Collections\RefundsCollection;
use Modules\Billing\database\factories\RefundFactory;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\RefundRefusedException;
use Modules\Billing\Transformers\RefundTransformer;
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
#[CollectedBy(RefundsCollection::class)]
class Refund extends Model implements Auditable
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

    /**
     * Asks the payment provider to make the refund, and writes the answer: the provider's id, or the refund is
     * deleted after a clear refusal. It throws no error of the provider.
     */
    public function confirm(): static
    {
        return ConfirmRefund::make()->handle($this);
    }

    /**
     * Gives the refund back when the payment provider accepted it.
     *
     * @throws RefundRefusedException when the provider refused the refund: it is deleted
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the refund has no provider's id
     */
    public function ensureConfirmed(): static
    {
        if (! $this->exists) {
            throw new RefundRefusedException;
        }

        if (! $this->provider_reference_id) {
            throw new PaymentProviderUnavailableException;
        }

        return $this;
    }

    /**
     * The refund's values in an audit entry. Never the provider's id.
     *
     * @return array{payment_id: int, currency: string, amount: int}
     */
    public function toAuditableArray(): array
    {
        return [
            'payment_id' => $this->payment_id,
            'currency' => $this->currency,
            'amount' => (int) $this->amount->getAmount(),
        ];
    }

    public static function transformer(): RefundTransformer
    {
        return new RefundTransformer;
    }

    protected static function newFactory(): RefundFactory
    {
        return RefundFactory::new();
    }
}
