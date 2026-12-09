<?php

namespace Modules\Billing\Tests\Unit\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Models\Refund;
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
use Stripe\Refund as StripeRefund;
use Stripe\Service\PaymentIntentService;
use Stripe\Service\RefundService;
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
        $payment = $this->pendingPayment(3719);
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
            ], ['idempotency_key' => "payment-{$payment->id}-pay"])
            ->andReturn(PaymentIntent::constructFrom($this->fixture('payment-intent')));

        $providerReferenceId = (new StripePayments)->pay($payment);

        $this->assertSame('pi_3QxTestPaymentIntent', $providerReferenceId);
    }

    #[Test]
    public function an_authorization_is_a_payment_intent_with_manual_capture_and_the_idempotency_key(): void
    {
        $payment = $this->pendingPayment(2500);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')
            ->once()
            ->with([
                'amount' => 2500,
                'currency' => 'aed',
                'customer' => 'cus_RxTestRider0001',
                'payment_method' => 'pm_1QxTestCardMastercard',
                'payment_method_types' => ['card'],
                'off_session' => true,
                'confirm' => true,
                'capture_method' => 'manual',
            ], ['idempotency_key' => "payment-{$payment->id}-authorize"])
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'requires_capture', 'amount_received' => 0]));

        $providerReferenceId = (new StripePayments)->authorize($payment);

        $this->assertSame('pi_3QxTestPaymentIntent', $providerReferenceId);
    }

    #[Test]
    #[TestWith(['pay'])]
    #[TestWith(['authorize'])]
    public function a_declined_card_is_a_refusal_with_the_decline_code(string $request): void
    {
        $payment = $this->pendingPayment(3719);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andThrow($this->cardError('payment-intent-card-declined'));
        $stripe->paymentIntents->shouldNotReceive('cancel');

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->{$request}($payment));

        $this->assertSame('insufficient_funds', $refusal->failureCode);
        $this->assertSame('pi_3QxTestPaymentIntent', $refusal->providerReference);
    }

    /**
     * A card error with no decline code, such as an expired card.
     */
    #[Test]
    public function a_card_error_with_no_decline_code_is_a_refusal_with_the_error_code(): void
    {
        $payment = $this->pendingPayment(3719);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')
            ->once()
            ->andThrow(CardException::factory('Your card has expired.', 402, stripeCode: 'expired_card'));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($payment));

        $this->assertSame('expired_card', $refusal->failureCode);
        $this->assertNull($refusal->providerReference);
    }

    /**
     * Stripe refuses an off-session payment that needs 3-D Secure with a card error.
     */
    #[Test]
    public function a_payment_refused_for_3d_secure_is_cancelled_at_stripe_and_is_a_refusal(): void
    {
        $payment = $this->pendingPayment(3719);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andThrow($this->cardError('payment-intent-authentication-required'));
        $stripe->paymentIntents->shouldReceive('cancel')
            ->once()
            ->with('pi_3QxTestPaymentIntent')
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'canceled']));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($payment));

        $this->assertSame('authentication_required', $refusal->failureCode);
        $this->assertSame('pi_3QxTestPaymentIntent', $refusal->providerReference);
    }

    #[Test]
    #[TestWith(['pay'])]
    #[TestWith(['authorize'])]
    public function a_payment_intent_that_waits_for_3d_secure_is_cancelled_at_stripe_and_is_a_refusal(string $request): void
    {
        $payment = $this->pendingPayment(3719);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')
            ->once()
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'requires_action', 'amount_received' => 0]));
        $stripe->paymentIntents->shouldReceive('cancel')
            ->once()
            ->with('pi_3QxTestPaymentIntent')
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'canceled']));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->{$request}($payment));

        $this->assertSame('authentication_required', $refusal->failureCode);
    }

    #[Test]
    public function a_cancel_after_3d_secure_that_fails_is_still_a_refusal(): void
    {
        $payment = $this->pendingPayment(3719);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andThrow($this->cardError('payment-intent-authentication-required'));
        $stripe->paymentIntents->shouldReceive('cancel')->once()->andThrow(ApiConnectionException::factory('Request timed out.'));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($payment));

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
        $payment = $this->pendingPayment(3719);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andThrow($exception::factory($message, $status));
        $stripe->paymentIntents->shouldNotReceive('cancel');

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->pay($payment);
    }

    /**
     * Stripe still works on the payment: the money did not move yet, and it may.
     */
    #[Test]
    public function a_payment_intent_that_is_still_processing_leaves_the_result_unknown(): void
    {
        $payment = $this->pendingPayment(3719);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')
            ->once()
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'processing', 'amount_received' => 0]));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->pay($payment);
    }

    /**
     * An authorization that took the money at once is not an authorization: the app does not call it a success.
     */
    #[Test]
    public function an_authorization_that_took_the_money_leaves_the_result_unknown(): void
    {
        $payment = $this->pendingPayment(2500);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('create')->once()->andReturn(PaymentIntent::constructFrom($this->fixture('payment-intent')));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->authorize($payment);
    }

    #[Test]
    public function the_payment_of_an_authorized_payment_captures_its_amount_with_the_idempotency_key(): void
    {
        $payment = $this->authorizedPayment(1900);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldNotReceive('create');
        $stripe->paymentIntents->shouldReceive('capture')
            ->once()
            ->with('pi_3QxTestPaymentIntent', ['amount_to_capture' => 1900], ['idempotency_key' => "payment-{$payment->id}-pay"])
            ->andReturn(PaymentIntent::constructFrom($this->fixture('payment-intent')));

        $providerReferenceId = (new StripePayments)->pay($payment);

        $this->assertSame('pi_3QxTestPaymentIntent', $providerReferenceId);
    }

    /**
     * Stripe dropped the authorization, or it was cancelled: the capture can never succeed.
     */
    #[Test]
    #[TestWith(['payment_intent_unexpected_state'])]
    #[TestWith(['charge_expired_for_capture'])]
    public function a_capture_of_an_authorization_that_is_gone_is_a_refusal_with_stripes_code(string $code): void
    {
        $payment = $this->authorizedPayment(1900);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('capture')
            ->once()
            ->andThrow(InvalidRequestException::factory('This PaymentIntent could not be captured.', 400, stripeCode: $code));

        $refusal = $this->refusalOf(fn (): string => (new StripePayments)->pay($payment));

        $this->assertSame($code, $refusal->failureCode);
        $this->assertSame('pi_3QxTestPaymentIntent', $refusal->providerReference);
    }

    /**
     * @param  class-string<ApiErrorException>  $exception
     */
    #[Test]
    #[TestWith([ApiConnectionException::class, 'Request timed out.', null], 'a timeout or a connection error')]
    #[TestWith([UnknownApiErrorException::class, 'An unknown error occurred.', 500], 'a 5xx answer')]
    #[TestWith([InvalidRequestException::class, 'Invalid request.', 400], 'an invalid request with another code')]
    public function any_other_failure_of_a_capture_leaves_the_result_unknown(string $exception, string $message, ?int $status): void
    {
        $payment = $this->authorizedPayment(1900);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('capture')->once()->andThrow($exception::factory($message, $status));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->pay($payment);
    }

    #[Test]
    public function a_cancel_cancels_the_payment_intent_with_the_idempotency_key(): void
    {
        $payment = $this->authorizedPayment(1900);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('cancel')
            ->once()
            ->with('pi_3QxTestPaymentIntent', [], ['idempotency_key' => "payment-{$payment->id}-release"])
            ->andReturn(PaymentIntent::constructFrom([...$this->fixture('payment-intent'), 'status' => 'canceled']));

        (new StripePayments)->release($payment);
    }

    #[Test]
    public function a_cancel_of_an_authorization_that_is_gone_is_a_refusal_with_stripes_code(): void
    {
        $payment = $this->authorizedPayment(1900);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('cancel')
            ->once()
            ->andThrow(InvalidRequestException::factory('This PaymentIntent could not be cancelled.', 400, stripeCode: 'payment_intent_unexpected_state'));

        $refusal = $this->refusalOf(fn () => (new StripePayments)->release($payment));

        $this->assertSame('payment_intent_unexpected_state', $refusal->failureCode);
    }

    #[Test]
    public function a_cancel_with_no_answer_leaves_the_result_unknown(): void
    {
        $payment = $this->authorizedPayment(1900);
        $stripe = $this->fakeStripe();
        $stripe->paymentIntents->shouldReceive('cancel')->once()->andThrow(ApiConnectionException::factory('Request timed out.'));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->release($payment);
    }

    #[Test]
    #[TestWith(['succeeded'])]
    #[TestWith(['pending'])]
    public function a_refund_is_one_stripe_refund_of_the_payment_intent_with_the_idempotency_key(string $status): void
    {
        $refund = $this->refundOf(700);
        $stripe = $this->fakeStripe();
        $stripe->refunds->shouldReceive('create')
            ->once()
            ->with(['payment_intent' => 'pi_3QxTestPaymentIntent', 'amount' => 700], ['idempotency_key' => "refund-{$refund->id}"])
            ->andReturn(StripeRefund::constructFrom([...$this->fixture('refund'), 'status' => $status]));

        $this->assertSame('re_3QxTestRefund', (new StripePayments)->refund($refund));
    }

    #[Test]
    #[TestWith(['amount_too_large'])]
    #[TestWith(['charge_already_refunded'])]
    #[TestWith(['charge_disputed'])]
    #[TestWith(['charge_not_refundable'])]
    #[TestWith(['refund_disputed_payment'])]
    public function a_refund_stripe_will_never_make_is_a_refusal_with_stripes_code(string $code): void
    {
        $refund = $this->refundOf(700);
        $stripe = $this->fakeStripe();
        $stripe->refunds->shouldReceive('create')
            ->once()
            ->andThrow(InvalidRequestException::factory('This refund cannot be made.', 400, stripeCode: $code));

        $refusal = $this->refusalOf(fn () => (new StripePayments)->refund($refund));

        $this->assertSame($code, $refusal->failureCode);
    }

    #[Test]
    #[TestWith(['failed', 'expired_or_canceled_card', 'expired_or_canceled_card'])]
    #[TestWith(['canceled', null, 'canceled'])]
    public function a_refund_that_stripe_answers_as_failed_or_canceled_is_a_refusal(string $status, ?string $failureReason, string $code): void
    {
        $refund = $this->refundOf(700);
        $stripe = $this->fakeStripe();
        $stripe->refunds->shouldReceive('create')
            ->once()
            ->andReturn(StripeRefund::constructFrom([...$this->fixture('refund'), 'status' => $status, 'failure_reason' => $failureReason]));

        $refusal = $this->refusalOf(fn () => (new StripePayments)->refund($refund));

        $this->assertSame($code, $refusal->failureCode);
    }

    #[Test]
    public function any_other_failure_of_a_refund_leaves_the_result_unknown(): void
    {
        $refund = $this->refundOf(700);
        $stripe = $this->fakeStripe();
        $stripe->refunds->shouldReceive('create')->once()->andThrow(ApiConnectionException::factory('Request timed out.'));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->refund($refund);
    }

    #[Test]
    public function a_refund_that_waits_for_an_action_leaves_the_result_unknown(): void
    {
        $refund = $this->refundOf(700);
        $stripe = $this->fakeStripe();
        $stripe->refunds->shouldReceive('create')
            ->once()
            ->andReturn(StripeRefund::constructFrom([...$this->fixture('refund'), 'status' => 'requires_action']));

        $this->expectException(PaymentProviderUnavailableException::class);

        (new StripePayments)->refund($refund);
    }

    /**
     * @param  callable(): mixed  $request
     */
    private function refusalOf(callable $request): PaymentRefusedException
    {
        try {
            $request();
        } catch (PaymentRefusedException $refusal) {
            return $refusal;
        }

        $this->fail('The request was not refused.');
    }

    private function pendingPayment(int $minorUnits): Payment
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => 'cus_RxTestRider0001']);

        return Payment::factory()->create([
            'billing_profile_id' => $profile->id,
            'payment_method_id' => PaymentMethod::factory()->for($profile)->create(['provider_reference' => 'pm_1QxTestCardMastercard'])->id,
            'currency' => 'AED',
            'amount' => Money::fromInt($minorUnits, new Currency('AED')),
        ]);
    }

    private function authorizedPayment(int $minorUnits): Payment
    {
        return Payment::factory()->authorized()->create([
            'currency' => 'AED',
            'amount' => Money::fromInt($minorUnits, new Currency('AED')),
            'provider_reference_id' => 'pi_3QxTestPaymentIntent',
        ]);
    }

    /**
     * A refund with no answer yet, of a succeeded payment of 3,719.
     */
    private function refundOf(int $minorUnits): Refund
    {
        $payment = Payment::factory()->succeeded()->create([
            'currency' => 'AED',
            'amount' => Money::fromInt(3719, new Currency('AED')),
            'provider_reference_id' => 'pi_3QxTestPaymentIntent',
        ]);

        return Refund::factory()->for($payment)->create([
            'amount' => Money::fromInt($minorUnits, new Currency('AED')),
            'provider_reference_id' => null,
        ]);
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
     * @return StripeClient&MockInterface its `paymentIntents` and its `refunds` are Mockery mocks
     */
    private function fakeStripe(): StripeClient&MockInterface
    {
        $client = Mockery::mock(StripeClient::class);
        $client->paymentIntents = Mockery::mock(PaymentIntentService::class);
        $client->refunds = Mockery::mock(RefundService::class);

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
