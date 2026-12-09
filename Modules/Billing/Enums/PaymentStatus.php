<?php

namespace Modules\Billing\Enums;

enum PaymentStatus: string
{
    /** The row exists, and the app does not know the provider's answer. */
    case Pending = 'pending';

    /** The provider reserved the amount on the card. The rider did not pay it yet. */
    case Authorized = 'authorized';

    /** The rider paid the amount. */
    case Succeeded = 'succeeded';

    /** The app gave the authorized amount back. The rider paid nothing. */
    case Released = 'released';

    /** The provider refused. */
    case Failed = 'failed';

    /** The app stopped the payment with no answer from the provider. The rider paid nothing through the app. */
    case Cancelled = 'cancelled';
}
