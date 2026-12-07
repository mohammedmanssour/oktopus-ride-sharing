<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\BillingProfile;
use Modules\Users\Models\User;

/**
 * Gives a user a billing profile and a customer at the payment provider. Each part is made only when it is
 * missing, so it is safe to run again: after registration, and again when the rider adds a card.
 *
 * Two runs at once give one profile: the unique index on the user has the last word.
 */
class CreateBillingProfile
{
    use AsFake,
        AsObject;

    /**
     * @throws PaymentProviderUnavailableException when the customer cannot be created; the profile stays
     */
    public function handle(User $user): BillingProfile
    {
        if (! $user->billingProfile) {
            $user->setRelation('billingProfile', $user->billingProfile()->createOrFirst());
        }

        Billing::customers()->ensure($user->billingProfile);

        return $user->billingProfile;
    }
}
