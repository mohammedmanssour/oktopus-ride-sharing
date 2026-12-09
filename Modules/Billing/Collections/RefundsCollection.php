<?php

namespace Modules\Billing\Collections;

use Illuminate\Database\Eloquent\Collection;
use Modules\Billing\Exceptions\DifferentCurrenciesException;
use Modules\Billing\Models\Refund;
use Modules\Shared\Support\Money;
use Money\Currency;

/**
 * The refunds of a query or a relation, such as the refunds of one payment.
 *
 * @extends Collection<int, Refund>
 */
class RefundsCollection extends Collection
{
    /**
     * The sum of the amounts, in the currency of the first refund. Zero in the app's currency for no refunds.
     *
     * @throws DifferentCurrenciesException when the refunds have more than one currency
     */
    public function total(): Money
    {
        $this->ensureSameCurrency();

        if ($this->isEmpty()) {
            return Money::zero();
        }

        return $this->reduce(
            fn (Money $total, Refund $refund): Money => $total->add($refund->amount),
            Money::zero(new Currency($this->first()->currency)),
        );
    }

    /**
     * @throws DifferentCurrenciesException when the refunds have more than one currency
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
