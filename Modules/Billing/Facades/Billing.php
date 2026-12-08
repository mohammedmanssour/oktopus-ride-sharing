<?php

namespace Modules\Billing\Facades;

use Illuminate\Support\Facades\Facade;
use Modules\Billing\Contracts\CustomersService;
use Modules\Billing\Contracts\PaymentMethodsService;
use Modules\Billing\Contracts\PaymentProvider;
use Modules\Billing\Contracts\PaymentsService;

/**
 * The payment provider that `billing.payments.provider` names (ADR 0008).
 *
 * The facade does not keep the resolved provider, so a test that puts its own fake in the container
 * gets it on the next call.
 *
 * @method static CustomersService customers()
 * @method static PaymentMethodsService paymentMethods()
 * @method static PaymentsService payments()
 *
 * @see PaymentProvider
 */
class Billing extends Facade
{
    /**
     * @var bool
     */
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return PaymentProvider::class;
    }
}
