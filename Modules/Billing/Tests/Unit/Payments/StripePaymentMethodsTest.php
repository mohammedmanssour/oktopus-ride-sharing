<?php

namespace Modules\Billing\Tests\Unit\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Payments\StripePaymentMethods;
use PHPUnit\Framework\Attributes\Test;
use Stripe\Customer;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentMethod as StripePaymentMethod;
use Stripe\Service\CustomerService;
use Stripe\Service\PaymentMethodService;
use Stripe\Service\SetupIntentService;
use Stripe\SetupIntent;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * The Stripe adapter against a mock Stripe client that answers with recorded Stripe objects. No test calls
 * the real Stripe API.
 */
class StripePaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_setup_starts_an_off_session_setup_intent_for_cards_for_the_stripe_customer(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $stripe = $this->fakeStripe();
        $stripe->setupIntents->shouldReceive('create')
            ->once()
            ->with(['payment_method_types' => ['card'], 'usage' => 'off_session', 'customer' => 'cus_RxTestRider0001'])
            ->andReturn(SetupIntent::constructFrom($this->fixture('setup-intent')));

        $setup = (new StripePaymentMethods)->startSetup($profile);

        $this->assertSame('seti_1QxTestSetupIntent_secret_RxTestSecretValue', $setup->client_secret);
    }

    #[Test]
    public function make_default_sets_the_default_at_stripe_and_fills_cashiers_columns(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $paymentMethod = PaymentMethod::factory()->for($profile)->create(['provider_reference' => 'pm_1QxTestCardMastercard']);
        $stripe = $this->fakeStripe();
        $stripe->customers->shouldReceive('retrieve')
            ->once()
            ->with('cus_RxTestRider0001', ['expand' => []])
            ->andReturn(Customer::constructFrom($this->fixture('customer')));
        $stripe->paymentMethods->shouldReceive('retrieve')
            ->once()
            ->with('pm_1QxTestCardMastercard')
            ->andReturn(StripePaymentMethod::constructFrom($this->fixture('payment-method')));
        $stripe->customers->shouldReceive('update')
            ->once()
            ->with('cus_RxTestRider0001', ['invoice_settings' => ['default_payment_method' => 'pm_1QxTestCardMastercard']])
            ->andReturn(Customer::constructFrom($this->fixture('customer')));

        (new StripePaymentMethods)->makeDefault($profile, $paymentMethod);

        $profile->refresh();
        $this->assertSame('mastercard', $profile->pm_type);
        $this->assertSame('0005', $profile->pm_last_four);
    }

    #[Test]
    public function detach_unlinks_the_card_at_stripe(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $paymentMethod = PaymentMethod::factory()->for($profile)->create(['provider_reference' => 'pm_1QxTestCardMastercard']);
        $stripe = $this->fakeStripe();
        $stripe->paymentMethods->shouldReceive('detach')
            ->once()
            ->with('pm_1QxTestCardMastercard')
            ->andReturn(StripePaymentMethod::constructFrom([...$this->fixture('payment-method'), 'customer' => null]));

        (new StripePaymentMethods)->detach($profile, $paymentMethod);
    }

    #[Test]
    public function a_card_stripe_no_longer_knows_counts_as_detached(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $paymentMethod = PaymentMethod::factory()->for($profile)->create(['provider_reference' => 'pm_1QxTestCardMastercard']);
        $stripe = $this->fakeStripe();
        $stripe->paymentMethods->shouldReceive('detach')
            ->once()
            ->andThrow(InvalidRequestException::factory("No such PaymentMethod: 'pm_1QxTestCardMastercard'", 404, stripeCode: 'resource_missing'));

        (new StripePaymentMethods)->detach($profile, $paymentMethod);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function any_other_refusal_of_a_detach_is_a_provider_failure(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $paymentMethod = PaymentMethod::factory()->for($profile)->create(['provider_reference' => 'pm_1QxTestCardMastercard']);
        $stripe = $this->fakeStripe();
        $stripe->paymentMethods->shouldReceive('detach')
            ->once()
            ->andThrow(InvalidRequestException::factory('The payment method is not attached to a customer.', 400, stripeCode: 'payment_method_unexpected_state'));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePaymentMethods)->detach($profile, $paymentMethod);
    }

    #[Test]
    public function a_stripe_failure_on_setup_is_a_provider_failure(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $stripe = $this->fakeStripe();
        $stripe->setupIntents->shouldReceive('create')->once()->andThrow(ApiConnectionException::factory('Request timed out.'));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePaymentMethods)->startSetup($profile);
    }

    #[Test]
    public function a_stripe_failure_on_make_default_is_a_provider_failure_and_leaves_cashiers_columns(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $paymentMethod = PaymentMethod::factory()->for($profile)->create();
        $stripe = $this->fakeStripe();
        $stripe->customers->shouldReceive('retrieve')->once()->andThrow(ApiConnectionException::factory('Request timed out.'));

        $this->expectException(PaymentProviderUnavailableException::class);

        try {
            (new StripePaymentMethods)->makeDefault($profile, $paymentMethod);
        } finally {
            $this->assertNull($profile->refresh()->pm_type);
        }
    }

    #[Test]
    public function a_stripe_failure_on_detach_is_a_provider_failure(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $paymentMethod = PaymentMethod::factory()->for($profile)->create();
        $stripe = $this->fakeStripe();
        $stripe->paymentMethods->shouldReceive('detach')->once()->andThrow(ApiConnectionException::factory('Request timed out.'));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePaymentMethods)->detach($profile, $paymentMethod);
    }

    /**
     * Puts a mock Stripe client in the container, with mock services. `Cashier::stripe()` resolves the client
     * with parameters, so it needs a binding, not an instance.
     *
     * @return StripeClient&MockInterface its `customers`, `setupIntents` and `paymentMethods` are Mockery mocks
     */
    private function fakeStripe(): StripeClient&MockInterface
    {
        $client = Mockery::mock(StripeClient::class);
        $client->customers = Mockery::mock(CustomerService::class);
        $client->setupIntents = Mockery::mock(SetupIntentService::class);
        $client->paymentMethods = Mockery::mock(PaymentMethodService::class);

        $this->app->bind(StripeClient::class, fn (): StripeClient => $client);

        return $client;
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(module_path('Billing', "Tests/Fixtures/Stripe/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
