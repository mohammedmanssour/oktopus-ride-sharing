<?php

namespace Modules\Billing\Tests\Support;

use Modules\Billing\Models\BillingProfile;
use Modules\Users\Models\User;

/**
 * Builds a rider whom Billing allows to request a trip: one with a default payment method.
 */
trait CreatesRidersWithPaymentMethods
{
    protected function riderWithPaymentMethod(): User
    {
        return BillingProfile::factory()->withDefaultPaymentMethod()->create()->user;
    }
}
