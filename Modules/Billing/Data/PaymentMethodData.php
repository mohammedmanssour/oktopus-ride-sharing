<?php

namespace Modules\Billing\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A card the payment provider attached to a rider's customer: its reference and safe display data.
 */
class PaymentMethodData
{
    use AsDTO;

    public string $provider_reference;

    public string $brand;

    public string $last4;

    public int $exp_month;

    public int $exp_year;
}
