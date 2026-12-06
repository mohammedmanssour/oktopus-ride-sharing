<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Billable;
use Modules\Billing\database\factories\BillingProfileFactory;
use Modules\Users\Models\User;

/**
 * A rider's billing profile: Cashier's billable model (ADR 0008), so the Users module carries no billing
 * columns. It holds the payment provider's customer and the rider's default payment method.
 *
 * @property int $id
 * @property int $user_id
 * @property ?string $stripe_id the Stripe customer id; null with the fake provider
 * @property ?string $pm_type the default payment method's brand, as Cashier writes it
 * @property ?string $pm_last_four the default payment method's last four digits, as Cashier writes it
 * @property ?int $default_payment_method_id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read User $user
 * @property-read ?PaymentMethod $defaultPaymentMethod
 */
class BillingProfile extends Model
{
    /** @use HasFactory<BillingProfileFactory> */
    use Billable,
        HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The saved cards that are not removed. Each one knows its profile, so `is_default` costs no query.
     *
     * @return HasMany<PaymentMethod, $this>
     */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class)->chaperone('billingProfile');
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function defaultPaymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'default_payment_method_id');
    }

    public function hasDefaultPaymentMethodId(): bool
    {
        return (bool) $this->default_payment_method_id;
    }

    /**
     * The name Cashier sends to Stripe when it creates the customer.
     */
    public function stripeName(): ?string
    {
        return $this->user->name;
    }

    /**
     * The email Cashier sends to Stripe when it creates the customer.
     */
    public function stripeEmail(): ?string
    {
        return $this->user->email;
    }

    protected static function newFactory(): BillingProfileFactory
    {
        return BillingProfileFactory::new();
    }
}
