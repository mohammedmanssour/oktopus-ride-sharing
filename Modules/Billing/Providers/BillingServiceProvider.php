<?php

namespace Modules\Billing\Providers;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Cashier\Cashier;
use Modules\Billing\Contracts\PaymentProvider;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Payments\FakePaymentProvider;
use Modules\Billing\Payments\StripePaymentProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\CurlClient;

class BillingServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Billing';

    protected string $moduleNameLower = 'billing';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->mergeConfigFrom(module_path($this->moduleName, 'config/config.php'), $this->moduleNameLower);
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));

        Cashier::useCustomerModel(BillingProfile::class);
        $this->limitStripeCalls();
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        $this->app->bind(PaymentProvider::class, fn (): PaymentProvider => $this->configuredPaymentProvider());
    }

    /**
     * The payment provider that `billing.payments.provider` names. An unknown name fails at once. The fake
     * comes from the container, so a test can put its own fake there.
     */
    private function configuredPaymentProvider(): PaymentProvider
    {
        $provider = (string) config('billing.payments.provider');

        return match ($provider) {
            'stripe' => $this->app->make(StripePaymentProvider::class),
            'fake' => $this->app->make(FakePaymentProvider::class),
            default => throw new InvalidArgumentException("Unknown payment provider [{$provider}]."),
        };
    }

    /**
     * Each Stripe call waits `billing.payments.timeout` seconds at most, with no retry. The Stripe SDK keeps
     * its HTTP client in one static slot, so this is set once for the process.
     */
    private function limitStripeCalls(): void
    {
        $client = new CurlClient;
        $client->setTimeout((int) config('billing.payments.timeout'));

        ApiRequestor::setHttpClient($client);
    }
}
