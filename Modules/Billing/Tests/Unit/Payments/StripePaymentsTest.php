<?php

namespace Modules\Billing\Tests\Unit\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Payments\StripePayments;
use Modules\Shared\Support\Money;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;
use Stripe\Exception\IdempotencyException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\RateLimitException;
use Stripe\Exception\UnknownApiErrorException;
use Stripe\PaymentIntent;
use Stripe\Service\PaymentIntentService;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * The Stripe adapter against a mock Stripe client that answers with recorded Stripe objects. No test calls
 * the real Stripe API.
 */
class StripePaymentsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_payment_is_one_off_session_payment_intent_confirmed_at_once_with_the_idempotency_key(): void
    {
        [$profile, $paymentMethod] = $this->riderWithCard();
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')
            ->once()
            ->with([
                'amount' => 3719,
                'currency' => 'aed',
                'customer' => 'cus_RxTestRider0001',
                'payment_method' => 'pm_1QxTestCardMastercard',
                'payment_method_types' => ['card'],
                'off_session' => true,
                'confirm' => true,
            ], ['idempotency_key' => 'trip-7-payment-1'])
            ->andReturn(PaymentIntent::constructFrom($this->fixture('payment-intent')));

        $providerReference = (new StripePayments)->pay($profile, $paymentMethod, Money::fromInt(3719, new Currency('AED')), 'trip-7-payment-1');

        $this->assertSame('pi_3QxTestPaymentIntent', $providerReference);
    }

    #[Test]
    public function a_declined_card_is_a_refusal_with_the_decline_code(): void
    {
        [$profile, $paymentMethod] = $this->riderWithCard();
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andThrow($this->cardError('payment-intent-card-declined'));
        $stripe->paymentIntents->shouldNotReceive('cancel');

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($profile, $paymentMethod, Money::fromInt(3719, new Currency('AED')), 'trip-7-payment-1'));

        $this->assertSame('insufficient_funds', $refusal->failureCode);
        $this->assertSame('pi_3QxTestPaymentIntent', $refusal->providerReference);
    }

    /**
     * A card error with no decline code, such as an expired card.
     */
    #[Test]
    public function a_card_error_with_no_decline_code_is_a_refusal_with_the_error_code(): void
    {
        [$profile, $paymentMethod] = $this->riderWithCard();
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')
            ->once()
            ->andThrow(CardException::factory('Your card has expired.', 402, stripeCode: 'expired_card'));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($profile, $paymentMethod, Money::fromInt(3719, new Currency('AED')), 'trip-7-payment-1'));

        $this->assertSame('expired_card', $refusal->failureCode);
        $this->assertNull($refusal->providerReference);
    }

    /**
     * Stripe refuses an off-session payment that needs 3-D Secure with a card error.
     */
    #[Test]
    public function a_payment_refused_for_3d_secure_is_cancelled_at_stripe_and_is_a_refusal(): void
    {
        [$profile, $paymentMethod] = $this->riderWithCard();
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andThrow($this->cardError('payment-intent-authentication-required'));
        $stripe->paymentIntents->shouldReceive('cancel')
            ->once()
            ->with('pi_3QxTestPaymentIntent')
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'canceled']));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($profile, $paymentMethod, Money::fromInt(3719, new Currency('AED')), 'trip-7-payment-1'));

        $this->assertSame('authentication_required', $refusal->failureCode);
        $this->assertSame('pi_3QxTestPaymentIntent', $refusal->providerReference);
    }

    #[Test]
    public function a_payment_intent_that_waits_for_3d_secure_is_cancelled_at_stripe_and_is_a_refusal(): void
    {
        [$profile, $paymentMethod] = $this->riderWithCard();
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')
            ->once()
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'requires_action', 'amount_received' => 0]));
        $stripe->paymentIntents->shouldReceive('cancel')
            ->once()
            ->with('pi_3QxTestPaymentIntent')
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'canceled']));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($profile, $paymentMethod, Money::fromInt(3719, new Currency('AED')), 'trip-7-payment-1'));

        $this->assertSame('authentication_required', $refusal->failureCode);
    }

    #[Test]
    public function a_cancel_that_fails_is_still_a_refusal(): void
    {
        [$profile, $paymentMethod] = $this->riderWithCard();
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andThrow($this->cardError('payment-intent-authentication-required'));
        $stripe->paymentIntents->shouldReceive('cancel')->once()->andThrow(ApiConnectionException::factory('Request timed out.'));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($profile, $paymentMethod, Money::fromInt(3719, new Currency('AED')), 'trip-7-payment-1'));

        $this->assertSame('authentication_required', $refusal->failureCode);
    }

    /**
     * Only a card error is a clear refusal. After any other failure the app does not know if the money moved.
     *
     * @param  class-string<ApiErrorException>  $exception
     */
    #[Test]
    #[TestWith([ApiConnectionException::class, 'Request timed out.', null], 'a timeout or a connection error')]
    #[TestWith([UnknownApiErrorException::class, 'An unknown error occurred.', 500], 'a 5xx answer')]
    #[TestWith([RateLimitException::class, 'Too many requests.', 429], 'a rate limit')]
    #[TestWith([InvalidRequestException::class, 'Invalid request.', 400], 'an invalid request')]
    #[TestWith([IdempotencyException::class, 'Keys for idempotent requests can only be used with the same parameters.', 400], 'a key used with other parameters')]
    public function any_failure_that_is_not_a_card_error_leaves_the_result_unknown(string $exception, string $message, ?int $status): void
    {
        [$profile, $paymentMethod] = $this->riderWithCard();
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andThrow($exception::factory($message, $status));
        $stripe->paymentIntents->shouldNotReceive('cancel');

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->pay($profile, $paymentMethod, Money::fromInt(3719, new Currency('AED')), 'trip-7-payment-1');
    }

    /**
     * Stripe still works on the payment: the money did not move yet, and it may.
     */
    #[Test]
    public function a_payment_intent_that_is_still_processing_leaves_the_result_unknown(): void
    {
        [$profile, $paymentMethod] = $this->riderWithCard();
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')
            ->once()
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'processing', 'amount_received' => 0]));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->pay($profile, $paymentMethod, Money::fromInt(3719, new Currency('AED')), 'trip-7-payment-1');
    }

    /**
     * @param  callable(): string  $pay
     */
    private function refusalOf(callable $pay): PaymentRefusedException
    {
        try {
            $pay();
        } catch (PaymentRefusedException $refusal) {
            return $refusal;
        }

        $this->fail('The payment was not refused.');
    }

    /**
     * @return array{BillingProfile, PaymentMethod}
     */
    private function riderWithCard(): array
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);

        return [$profile, PaymentMethod::factory()->for($profile)->create(['provider_reference' => 'pm_1QxTestCardMastercard'])];
    }

    /**
     * A card error as the Stripe SDK builds it from the recorded error body.
     */
    private function cardError(string $fixture): CardException
    {
        $body = $this->fixture($fixture);

        return CardException::factory(
            $body['error']['message'],
            402,
            jsonBody: $body,
            stripeCode: $body['error']['code'],
            declineCode: $body['error']['decline_code'],
        );
    }

    /**
     * Puts a mock Stripe client in the container, with a mock service. `Cashier::stripe()` resolves the client
     * with parameters, so it needs a binding, not an instance.
     *
     * @return StripeClient&MockInterface its `paymentIntents` is a Mockery mock
     */
    private function fakeStripe(): StripeClient&MockInterface
    {
        $client = Mockery::mock(StripeClient::class);
        $client->paymentIntents = Mockery::mock(PaymentIntentService::class);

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
