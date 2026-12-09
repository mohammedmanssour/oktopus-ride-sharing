<?php

namespace Modules\Billing\Events;

use Modules\Billing\Models\Refund;
use Modules\Shared\Events\AdminAction;
use Modules\Users\Models\User;

/**
 * An admin asked for a refund of a payment through the admin panel. The refund did not exist before, so its
 * original is null. It is published before the payment provider answers: PaymentRefunded says that the
 * provider accepted the refund.
 */
class RefundCreated extends AdminAction
{
    /**
     * @param  User  $admin  the admin who asked for the refund
     * @param  Refund  $refund  the new refund, with no provider's id yet
     * @param  array<string, mixed>  $changes  the refund's audit values, see Refund::toAuditableArray(), and the admin's reason
     */
    public function __construct(User $admin, Refund $refund, array $changes)
    {
        parent::__construct($admin, $refund, $changes);
    }

    public function action(): string
    {
        return 'refund.created';
    }
}
