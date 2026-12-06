<?php

namespace Modules\Billing\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Data\PaymentMethodSetupData;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Facades\Billing;
use Modules\Users\Models\User;

/**
 * A rider starts adding a card, and the payment provider starts a setup. The card itself goes from the user
 * app straight to the provider; the app saves it only when the provider says it is attached.
 *
 * The profile and the customer are normally made after registration. They are made here too when they are
 * missing: the registration job has not run yet, or the user did not register through the app's form.
 */
class StartPaymentMethodSetup
{
    use AsFake,
        AsObject;

    /**
     * @throws PaymentProviderUnavailableException
     */
    public function handle(User $rider): PaymentMethodSetupData
    {
        $profile = CreateBillingProfile::make()->handle($rider);

        return Billing::paymentMethods()->startSetup($profile);
    }
}
