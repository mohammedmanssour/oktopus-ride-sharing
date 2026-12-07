<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Billing\database\factories\LedgerEntryFactory;
use Modules\Billing\Enums\LedgerEntryStatus;
use Modules\Billing\Enums\LedgerEntryType;
use Modules\Billing\Transformers\PaymentTransformer;
use Modules\Shared\Casts\Money as MoneyCast;
use Modules\Shared\Support\Money;

/**
 * One money movement in the ledger (ADR 0010). A row is never removed; only its status, provider reference,
 * failure code and settle time change, and only while it is pending.
 *
 * @property int $id
 * @property int $trip_id
 * @property int $billing_profile_id
 * @property ?int $payment_method_id null when the rider had no default payment method
 * @property LedgerEntryType $type
 * @property LedgerEntryStatus $status
 * @property Money $amount
 * @property string $currency
 * @property string $idempotency_key the unique name of the request to the payment provider
 * @property ?string $provider_reference the payment provider's id for the movement, such as Stripe's `pi_...`
 * @property ?string $failure_code why the entry failed: the provider's code, or `no_payment_method`
 * @property ?Carbon $settled_at when the entry left pending
 * @property ?Carbon $created_at when the app started the movement
 * @property ?Carbon $updated_at
 * @property-read BillingProfile $billingProfile
 * @property-read ?PaymentMethod $paymentMethod
 */
class LedgerEntry extends Model
{
    /** @use HasFactory<LedgerEntryFactory> */
    use HasFactory;

    /**
     * The failure code of a payment for a rider with no default payment method.
     */
    public const string NoPaymentMethod = 'no_payment_method';

    /**
     * The currency comes before the amount, so the Money cast checks the amount against it.
     *
     * @var list<string>
     */
    protected $fillable = [
        'trip_id',
        'billing_profile_id',
        'payment_method_id',
        'type',
        'status',
        'currency',
        'amount',
        'idempotency_key',
        'provider_reference',
        'failure_code',
        'settled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LedgerEntryType::class,
            'status' => LedgerEntryStatus::class,
            'amount' => MoneyCast::class.':currency',
            'settled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BillingProfile, $this>
     */
    public function billingProfile(): BelongsTo
    {
        return $this->belongsTo(BillingProfile::class);
    }

    /**
     * The card the movement uses, also after the rider removed it.
     *
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class)->withTrashed();
    }

    /**
     * Only payments.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function payments(Builder $query): void
    {
        $query->where($query->qualifyColumn('type'), LedgerEntryType::Payment);
    }

    public function isPending(): bool
    {
        return $this->status === LedgerEntryStatus::Pending;
    }

    /**
     * Moves a pending entry to its result with one conditional update on the status "pending", so two retries
     * at once settle it once: an entry that was settled already keeps its first result. The loaded entry takes
     * the row's values in both cases.
     */
    public function settle(LedgerEntryStatus $status, ?string $providerReference, ?string $failureCode = null): void
    {
        self::query()
            ->whereKey($this->id)
            ->where('status', LedgerEntryStatus::Pending)
            ->update([
                'status' => $status,
                'provider_reference' => $providerReference,
                'failure_code' => $failureCode,
                'settled_at' => now(),
                $this->getUpdatedAtColumn() => $this->freshTimestamp(),
            ]);

        $this->refresh();
    }

    public static function paymentTransformer(): PaymentTransformer
    {
        return new PaymentTransformer;
    }

    protected static function newFactory(): LedgerEntryFactory
    {
        return LedgerEntryFactory::new();
    }
}
