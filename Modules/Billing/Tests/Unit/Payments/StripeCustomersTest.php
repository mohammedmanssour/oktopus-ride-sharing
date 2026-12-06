<?php

namespace Modules\Billing\Tests\Unit\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Payments\StripeCustomers;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Stripe\Customer;
use Stripe\Exception\ApiConnectionException;
use Stripe\Service\CustomerService;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * The Stripe customers adapter against a mock Stripe client that answers with recorded Stripe objects.
 */
class StripeCustomersTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_profile_with_no_customer_gets_one_with_the_riders_name_and_email(): void
    {
        $profile = BillingProfile::factory()->for(User::factory()->state(['name' => 'Test Rider', 'email' => 'rider@example.com']))->create();
        $customers = $this->fakeStripeCustomers();
        $customers->shouldReceive('create')
            ->once()
            ->with(['name' => 'Test Rider', 'email' => 'rider@example.com'], [])
            ->andReturn(Customer::constructFrom($this->fixture('customer')));

        (new StripeCustomers)->ensure($profile);

        $this->assertSame('cus_RxTestRider0001', $profile->refresh()->stripe_id);
    }

    #[Test]
    public function a_profile_with_a_customer_keeps_it_and_calls_no_stripe(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);
        $this->fakeStripeCustomers()->shouldNotReceive('create');

        (new StripeCustomers)->ensure($profile);

        $this->assertSame('cus_RxTestRider0001', $profile->refresh()->stripe_id);
    }

    #[Test]
    public function a_stripe_failure_is_a_provider_failure_and_saves_no_customer(): void
    {
        $profile = BillingProfile::factory()->create();
        $this->fakeStripeCustomers()->shouldReceive('create')->once()->andThrow(ApiConnectionException::factory('Request timed out.'));

        try {
            (new StripeCustomers)->ensure($profile);
            $this->fail('The customer was created.');
        } catch (PaymentProviderUnavailableException $exception) {
            $this->assertInstanceOf(ApiConnectionException::class, $exception->getPrevious());
        }

        $this->assertNull($profile->refresh()->stripe_id);
    }

    /**
     * Puts a mock Stripe client in the container and returns its mock customers service. `Cashier::stripe()`
     * resolves the client with parameters, so it needs a binding, not an instance.
     */
    private function fakeStripeCustomers(): CustomerService&MockInterface
    {
        $client = Mockery::mock(StripeClient::class);
        $client->customers = Mockery::mock(CustomerService::class);

        $this->app->bind(StripeClient::class, fn (): StripeClient => $client);

        return $client->customers;
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(module_path('Billing', "Tests/Fixtures/Stripe/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
