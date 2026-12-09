<?php

namespace Modules\Billing\Collections;

use Illuminate\Database\Eloquent\Collection;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\DifferentCurrenciesException;
use Modules\Billing\Models\Payment;
use Modules\Shared\Support\Money;
use Money\Currency;

/**
 * The payments of a query or a relation, such as the payments of one trip.
 *
 * @extends Collection<int, Payment>
 */
class PaymentsCollection extends Collection
{
    /**
     * The payments the rider paid.
     */
    public function succeeded(): static
    {
        return $this->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Succeeded);
    }

    /**
     * The payments with money reserved on the rider's card and not taken yet.
     */
    public function authorized(): static
    {
        return $this->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Authorized);
    }

    /**
     * The payments the provider refused.
     */
    public function failed(): static
    {
        return $this->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Failed);
    }

    /**
     * Whether the provider refused one payment or more.
     */
    public function hasFailedPayments(): bool
    {
        return $this->failed()->isNotEmpty();
    }

    /**
     * The payments with no answer from the provider yet.
     */
    public function pending(): static
    {
        return $this->filter(fn (Payment $payment): bool => $payment->status === PaymentStatus::Pending);
    }

    /**
     * The payments that still wait for the provider to take their money: authorized or pending.
     */
    public function pendingCollection(): static
    {
        return $this->filter(fn (Payment $payment): bool => in_array($payment->status, [PaymentStatus::Authorized, PaymentStatus::Pending], true));
    }

    /**
     * The sum of the amounts, in the currency of the first payment. Zero in the app's currency for no payments.
     *
     * @throws DifferentCurrenciesException when the payments have more than one currency
     */
    public function total(): Money
    {
        $this->ensureSameCurrency();

        if ($this->isEmpty()) {
            return Money::zero();
        }

        return $this->reduce(
            fn (Money $total, Payment $payment): Money => $total->add($payment->amount),
            Money::zero(new Currency($this->first()->currency)),
        );
    }

    /**
     * @throws DifferentCurrenciesException when the payments have more than one currency
     */
    public function ensureSameCurrency(): static
    {
        $currencies = $this->pluck('currency')->unique();

        if ($currencies->count() > 1) {
            throw new DifferentCurrenciesException($currencies->values()->all());
        }

        return $this;
    }
}
