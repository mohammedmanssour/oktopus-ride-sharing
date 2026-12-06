<?php

namespace Modules\Billing\Tests\Unit\Providers;

use InvalidArgumentException;
use Laravel\Cashier\Cashier;
use Modules\Billing\Contracts\PaymentProvider;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Payments\FakeCustomers;
use Modules\Billing\Payments\FakePaymentMethods;
use Modules\Billing\Payments\FakePaymentProvider;
use Modules\Billing\Payments\StripeCustomers;
use Modules\Billing\Payments\StripePaymentMethods;
use Modules\Billing\Payments\StripePaymentProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BillingServiceProviderTest extends TestCase
{
    #[Test]
    public function tests_use_the_fake_payment_provider(): void
    {
        $this->assertInstanceOf(FakePaymentProvider::class, $this->app->make(PaymentProvider::class));
    }

    #[Test]
    public function stripe_is_the_payment_provider_when_payment_provider_is_not_set(): void
    {
        $saved = [$_ENV['PAYMENT_PROVIDER'] ?? null, $_SERVER['PAYMENT_PROVIDER'] ?? null, getenv('PAYMENT_PROVIDER')];
        unset($_ENV['PAYMENT_PROVIDER'], $_SERVER['PAYMENT_PROVIDER']);
        putenv('PAYMENT_PROVIDER');

        try {
            $config = require module_path('Billing', 'config/config.php');
        } finally {
            [$_ENV['PAYMENT_PROVIDER'], $_SERVER['PAYMENT_PROVIDER']] = [$saved[0], $saved[1]];
            putenv('PAYMENT_PROVIDER='.$saved[2]);
        }

        $this->assertSame('stripe', $config['payments']['provider']);
    }

    #[Test]
    public function a_stripe_call_waits_5_seconds_by_default(): void
    {
        $config = require module_path('Billing', 'config/config.php');

        $this->assertSame(5, $config['payments']['timeout']);
    }

    /**
     * @param  class-string<PaymentProvider>  $adapter
     * @param  class-string  $customers
     * @param  class-string  $paymentMethods
     */
    #[Test]
    #[TestWith(['stripe', StripePaymentProvider::class, StripeCustomers::class, StripePaymentMethods::class])]
    #[TestWith(['fake', FakePaymentProvider::class, FakeCustomers::class, FakePaymentMethods::class])]
    public function the_billing_facade_reaches_the_configured_provider(string $provider, string $adapter, string $customers, string $paymentMethods): void
    {
        config(['billing.payments.provider' => $provider]);

        $this->assertInstanceOf($adapter, $this->app->make(PaymentProvider::class));
        $this->assertInstanceOf($customers, Billing::customers());
        $this->assertInstanceOf($paymentMethods, Billing::paymentMethods());
    }

    #[Test]
    public function an_unknown_payment_provider_fails_at_once(): void
    {
        config(['billing.payments.provider' => 'paypal']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown payment provider [paypal].');

        $this->app->make(PaymentProvider::class);
    }

    #[Test]
    public function cashier_bills_the_billing_profile(): void
    {
        $this->assertSame(BillingProfile::class, Cashier::$customerModel);
    }
}
