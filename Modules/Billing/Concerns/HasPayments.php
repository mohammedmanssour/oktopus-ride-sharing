<?php

namespace Modules\Billing\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Billing\Collections\PaymentsCollection;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Shared\Support\Money;
use Money\Currency;

/**
 * The payments of a trip, and whether they cover its final fare. Both answers read the loaded relation:
 * call `load('payments')` first when the payments may have changed.
 *
 * @property-read PaymentsCollection $payments
 * @property-read bool $is_fully_paid
 * @property-read bool $is_partially_paid
 */
trait HasPayments
{
    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Only the trips with a final fare that their succeeded payments do not cover. A trip without a final
     * fare owes nothing yet, so the scope leaves it out.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function whereNotFullyPaid(Builder $query): void
    {
        $paid = Payment::query()
            ->selectRaw('coalesce(sum(amount), 0)')
            ->whereColumn('payments.trip_id', $query->qualifyColumn('id'))
            ->where('status', PaymentStatus::Succeeded);

        $query->whereNotNull($query->qualifyColumn('final_fare'))
            ->where($query->qualifyColumn('final_fare'), '>', $paid);
    }

    /**
     * The sum of the succeeded payments, in the trip's currency. Zero for no succeeded payment.
     */
    public function getPaidAmount(): Money
    {
        $succeeded = $this->payments->succeeded();

        if ($succeeded->isEmpty()) {
            return Money::zero(new Currency($this->currency));
        }

        return $succeeded->total();
    }

    /**
     * Whether the succeeded payments cover the final fare. False before the completion: no final fare yet.
     *
     * @return Attribute<bool, never>
     */
    protected function isFullyPaid(): Attribute
    {
        return Attribute::get(fn (): bool => $this->final_fare && $this->getPaidAmount()->isPositive() && $this->final_fare->lessThanOrEqual($this->getPaidAmount()));
    }

    /**
     * Whether the succeeded payments cover a part of the final fare, and not all of it.
     *
     * @return Attribute<bool, never>
     */
    protected function isPartiallyPaid(): Attribute
    {
        return Attribute::get(fn (): bool => $this->final_fare && $this->getPaidAmount()->isPositive() && $this->final_fare->greaterThan($this->getPaidAmount()));
    }
}
