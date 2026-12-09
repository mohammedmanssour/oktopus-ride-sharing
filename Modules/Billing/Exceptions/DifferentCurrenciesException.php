<?php

namespace Modules\Billing\Exceptions;

use LogicException;

/**
 * Payments or refunds in more than one currency were treated as one sum. It is a defect in the code, not a
 * rider's mistake: the payments of one trip have the trip's currency, and the refunds of one payment have
 * the payment's currency.
 */
class DifferentCurrenciesException extends LogicException
{
    /**
     * @param  list<string>  $currencies
     */
    public function __construct(array $currencies)
    {
        parent::__construct('The amounts have different currencies: '.implode(', ', $currencies).'.');
    }
}
