<?php

namespace Modules\Billing\Events;

use Illuminate\Queue\SerializesModels;
use Modules\Billing\Models\Refund;

/**
 * The payment provider accepted a refund of a payment: the money goes back to the rider.
 */
class PaymentRefunded
{
    use SerializesModels;

    public function __construct(public readonly Refund $refund) {}
}
