<?php

namespace Modules\Billing\Enums;

/**
 * The kind of money movement a ledger entry records. Each later step adds its own: hold, capture, release,
 * refund.
 */
enum LedgerEntryType: string
{
    /**
     * Money taken from a rider's payment method for a trip.
     */
    case Payment = 'payment';
}
