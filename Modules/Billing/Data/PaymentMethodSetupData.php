<?php

namespace Modules\Billing\Data;

use MohammedManssour\DTO\Concerns\AsDTO;

/**
 * A setup the payment provider started: the user app gives the client secret to the provider's SDK,
 * which collects the card and finishes the setup.
 */
class PaymentMethodSetupData
{
    use AsDTO;

    public string $client_secret;
}
