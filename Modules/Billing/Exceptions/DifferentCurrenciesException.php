<?php

namespace Modules\Billing\Exceptions;

use LogicException;

/**
 * Payments in more than one currency were treated as one sum. It is a defect in the code, not a rider's
 * mistake: the payments of one trip have the trip's currency.
 */
class DifferentCurrenciesException extends LogicException
{
    /**
     * @param  list<string>  $currencies
     */
    public function __construct(array $currencies)
    {
        parent::__construct('The payments have different currencies: '.implode(', ', $currencies).'.');
    }
}
