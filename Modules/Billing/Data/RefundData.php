<?php

namespace Modules\Billing\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * What an admin asks for a refund of a payment: the amount in minor units of the payment's currency, and why.
 */
class RefundData
{
    use AsDTO;

    public int $amount;

    public string $reason;
}
