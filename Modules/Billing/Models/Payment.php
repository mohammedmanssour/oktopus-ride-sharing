<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Billing\Actions\AuthorizePayment;
use Modules\Billing\Actions\CollectPayment;
use Modules\Billing\Actions\RefundPayment;
use Modules\Billing\Actions\ReleaseAuthorizedPayment;
use Modules\Billing\Collections\PaymentsCollection;
use Modules\Billing\Collections\RefundsCollection;
use Modules\Billing\database\factories\PaymentFactory;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentAuthorizationRefusedException;
use Modules\Billing\Exceptions\PaymentNotAuthorizedException;
use Modules\Billing\Exceptions\PaymentNotRefundableException;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\RefundExceedsPaymentException;
use Modules\Billing\Transformers\PaymentTransformer;
use Modules\Shared\Casts\Money as MoneyCast;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Money\Currency;

/**
 * One payment of a trip, from one card of the rider's billing profile. A trip can have more than one.
 *
 * @property int $id
 * @property int $trip_id
 * @property int $billing_profile_id
 * @property int $payment_method_id
 * @property string $currency
 * @property Money $amount
 * @property PaymentStatus $status
 * @property ?string $provider_reference_id the payment provider's id for the payment, such as Stripe's `pi_...`; null until the provider answers
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read Trip $trip
 * @property-read BillingProfile $billingProfile
 * @property-read PaymentMethod $paymentMethod
 * @property-read RefundsCollection $refunds
 */
#[CollectedBy(PaymentsCollection::class)]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * The currency comes before the amount, so the Money cast checks the amount against it.
     *
     * @var list<string>
     */
    protected $fillable = [
        'trip_id',
        'billing_profile_id',
        'payment_method_id',
        'currency',
        'amount',
        'status',
        'provider_reference_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class.':currency',
            'status' => PaymentStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /**
     * @return BelongsTo<BillingProfile, $this>
     */
    public function billingProfile(): BelongsTo
    {
        return $this->belongsTo(BillingProfile::class);
    }

    /**
     * The card of the payment. A removed card stays readable here.
     *
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class)->withTrashed();
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * The key of one request to the payment provider for this payment: `authorize`, `pay` or `release`. The
     * provider runs a request with the same key once.
     */
    public function idempotencyKey(string $request): string
    {
        return "payment-{$this->id}-{$request}";
    }

    /**
     * Asks the payment provider to reserve the amount, and writes the answer on the payment.
     *
     * @throws PaymentAuthorizationRefusedException on a clear refusal: the payment is failed
     * @throws PaymentProviderUnavailableException when the provider gave no final answer: the payment is cancelled
     */
    public function authorize(): static
    {
        return AuthorizePayment::make()->handle($this);
    }

    /**
     * Asks the payment provider to take the amount, and writes the answer on the payment. It throws no error
     * of the provider.
     */
    public function charge(): static
    {
        return CollectPayment::make()->handle($this);
    }

    /**
     * Asks the payment provider to give the authorized amount back, and marks the payment released. It throws
     * no error of the provider.
     *
     * @throws PaymentNotAuthorizedException when the payment is not authorized
     */
    public function release(): static
    {
        return ReleaseAuthorizedPayment::make()->handle($this);
    }

    /**
     * The app stops the payment with no answer from the provider. It sends nothing to the provider.
     */
    public function cancel(): bool
    {
        return $this->update(['status' => PaymentStatus::Cancelled]);
    }

    /**
     * Gives a part or all of the payment back to the rider. It throws no error of the provider: a refund the
     * provider refused is deleted, and a refund with no answer has no provider's id.
     *
     * @throws PaymentNotRefundableException when the payment is not succeeded
     * @throws RefundExceedsPaymentException when the amount is more than the payment has left
     */
    public function refund(Money $amount): Refund
    {
        return RefundPayment::make()->handle($this, $amount);
    }

    /**
     * The sum of the refunds of the payment, also the ones with no answer from the provider yet. Zero for no
     * refund. It reads the loaded relation.
     */
    public function getRefundedAmount(): Money
    {
        if ($this->refunds->isEmpty()) {
            return Money::zero(new Currency($this->currency));
        }

        return $this->refunds->total();
    }

    public static function transformer(): PaymentTransformer
    {
        return new PaymentTransformer;
    }

    protected static function newFactory(): PaymentFactory
    {
        return PaymentFactory::new();
    }
}
