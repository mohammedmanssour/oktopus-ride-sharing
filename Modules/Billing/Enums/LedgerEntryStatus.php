<?php

namespace Modules\Billing\Enums;

/**
 * What the app knows about a money movement. Pending means the app does not know the result yet: the payment
 * provider has not answered, or its answer was lost. Failed means the provider clearly refused.
 */
enum LedgerEntryStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
