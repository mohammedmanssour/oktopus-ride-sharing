<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Billing\database\factories\PaymentMethodFactory;
use Modules\Billing\Transformers\PaymentMethodTransformer;

/**
 * A card a rider saved to pay for trips. The payment provider keeps the card; this row keeps only the
 * provider's reference and safe display data. A removed card is soft-deleted.
 *
 * @property int $id
 * @property int $billing_profile_id
 * @property string $provider_reference the payment provider's id for the card, such as Stripe's `pm_...`
 * @property string $brand
 * @property string $last4
 * @property int $exp_month
 * @property int $exp_year
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property ?Carbon $deleted_at
 * @property-read BillingProfile $billingProfile
 */
class PaymentMethod extends Model
{
    /** @use HasFactory<PaymentMethodFactory> */
    use HasFactory,
        SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'billing_profile_id',
        'provider_reference',
        'brand',
        'last4',
        'exp_month',
        'exp_year',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'exp_month' => 'integer',
            'exp_year' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<BillingProfile, $this>
     */
    public function billingProfile(): BelongsTo
    {
        return $this->belongsTo(BillingProfile::class);
    }

    public function isDefault(): bool
    {
        return $this->billingProfile->default_payment_method_id === $this->id;
    }

    public static function transformer(): PaymentMethodTransformer
    {
        return new PaymentMethodTransformer;
    }

    protected static function newFactory(): PaymentMethodFactory
    {
        return PaymentMethodFactory::new();
    }
}
