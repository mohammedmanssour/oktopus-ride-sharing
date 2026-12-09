<?php

namespace Modules\Billing\Tests\Feature\Listeners;

use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Modules\Billing\Listeners\SyncStripePaymentMethods;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Stripe's payment method webhooks, sent signed to Cashier's `/stripe/webhook` route from recorded payloads.
 * The queue is sync here, so the queued listener runs in the request, and an error of the job shows as the
 * answer of the request.
 * The payment provider behind the Actions is the fake, so a default change calls no outside service.
 */
class SyncStripePaymentMethodsTest extends TestCase
{
    use FakesPaymentProvider,
        RefreshDatabase;

    private const string WebhookSecret = 'whsec_test_secret';

    private const string Customer = 'cus_RxTestRider0001';

    private const string Card = 'pm_1QxTestCardMastercard';

    #[Test]
    public function an_attached_card_for_a_profile_with_no_default_is_saved_and_becomes_the_default(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => self::Customer]);

        $this->sendWebhook('payment-method-attached')->assertOk();

        $paymentMethod = PaymentMethod::query()->sole();
        $this->assertSame($profile->id, $paymentMethod->billing_profile_id);
        $this->assertSame(self::Card, $paymentMethod->provider_reference);
        $this->assertSame('mastercard', $paymentMethod->brand);
        $this->assertSame('0005', $paymentMethod->last4);
        $this->assertSame(8, $paymentMethod->exp_month);
        $this->assertSame(2029, $paymentMethod->exp_year);
        $profile->refresh();
        $this->assertSame($paymentMethod->id, $profile->default_payment_method_id);
        $this->assertSame('mastercard', $profile->pm_type);
        $this->assertSame('0005', $profile->pm_last_four);
    }

    #[Test]
    public function an_attached_card_for_a_profile_with_a_default_keeps_that_default(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create(['stripe_id' => self::Customer]);
        $default = $profile->default_payment_method_id;

        $this->sendWebhook('payment-method-attached')->assertOk();

        $this->assertSame(2, $profile->paymentMethods()->count());
        $this->assertSame($default, $profile->refresh()->default_payment_method_id);
    }

    #[Test]
    public function the_same_attached_event_twice_leaves_one_card(): void
    {
        BillingProfile::factory()->create(['stripe_id' => self::Customer]);

        $this->sendWebhook('payment-method-attached')->assertOk();
        $this->sendWebhook('payment-method-attached')->assertOk();

        $this->assertSame(1, PaymentMethod::query()->count());
    }

    #[Test]
    public function an_attached_card_for_an_unknown_customer_is_ignored(): void
    {
        $this->sendWebhook('payment-method-attached')->assertOk();

        $this->assertSame(0, PaymentMethod::query()->count());
    }

    #[Test]
    public function an_attached_payment_method_that_is_not_a_card_is_ignored(): void
    {
        BillingProfile::factory()->create(['stripe_id' => self::Customer]);

        $this->sendWebhook('payment-method-attached', ['type' => 'link', 'card' => null])->assertOk();

        $this->assertSame(0, PaymentMethod::query()->count());
    }

    #[Test]
    public function a_provider_failure_while_making_the_first_card_the_default_fails_the_job_and_the_next_try_saves_the_card(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => self::Customer]);
        $this->fakePaymentProvider()->paymentMethods()->fails();

        $this->sendWebhook('payment-method-attached')->assertServiceUnavailable();
        $this->assertNull($profile->refresh()->default_payment_method_id);

        $this->sendWebhook('payment-method-attached')->assertOk();
        $this->assertSame(PaymentMethod::query()->sole()->id, $profile->refresh()->default_payment_method_id);
    }

    #[Test]
    public function a_late_attached_event_does_not_bring_back_a_removed_card(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create(['stripe_id' => self::Customer]);
        $removed = PaymentMethod::factory()->for($profile)->create(['provider_reference' => self::Card]);
        $removed->delete();

        $this->sendWebhook('payment-method-attached')->assertOk();

        $this->assertSoftDeleted($removed);
        $this->assertSame(2, PaymentMethod::withTrashed()->count());
    }

    #[Test]
    public function a_detached_card_that_is_not_the_default_is_soft_deleted(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create(['stripe_id' => self::Customer]);
        $default = $profile->default_payment_method_id;
        $card = PaymentMethod::factory()->for($profile)->create(['provider_reference' => self::Card]);

        $this->sendWebhook('payment-method-detached')->assertOk();

        $this->assertSoftDeleted($card);
        $this->assertSame($default, $profile->refresh()->default_payment_method_id);
    }

    #[Test]
    public function a_detached_default_hands_the_default_to_the_newest_card_left(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => self::Customer]);
        $older = PaymentMethod::factory()->for($profile)->create();
        $newest = PaymentMethod::factory()->for($profile)->create(['brand' => 'amex', 'last4' => '8431']);
        $default = PaymentMethod::factory()->for($profile)->create(['provider_reference' => self::Card]);
        $profile->default_payment_method_id = $default->id;
        $profile->save();

        $this->sendWebhook('payment-method-detached')->assertOk();

        $this->assertSoftDeleted($default);
        $profile->refresh();
        $this->assertSame($newest->id, $profile->default_payment_method_id);
        $this->assertSame('amex', $profile->pm_type);
        $this->assertSame('8431', $profile->pm_last_four);
        $this->assertNotSoftDeleted($older);
    }

    #[Test]
    public function a_detached_only_card_leaves_the_profile_with_no_default(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => self::Customer]);
        $card = PaymentMethod::factory()->for($profile)->create(['provider_reference' => self::Card]);
        $profile->default_payment_method_id = $card->id;
        $profile->pm_type = 'visa';
        $profile->pm_last_four = '4242';
        $profile->save();

        $this->sendWebhook('payment-method-detached')->assertOk();

        $this->assertSoftDeleted($card);
        $profile->refresh();
        $this->assertNull($profile->default_payment_method_id);
        $this->assertNull($profile->pm_type);
        $this->assertNull($profile->pm_last_four);
    }

    #[Test]
    public function a_provider_failure_while_handing_on_the_default_changes_nothing_and_the_next_try_removes_the_card(): void
    {
        $profile = BillingProfile::factory()->create(['stripe_id' => self::Customer]);
        $newest = PaymentMethod::factory()->for($profile)->create();
        $default = PaymentMethod::factory()->for($profile)->create(['provider_reference' => self::Card]);
        $profile->default_payment_method_id = $default->id;
        $profile->save();
        $this->fakePaymentProvider()->paymentMethods()->fails();

        $this->sendWebhook('payment-method-detached')->assertServiceUnavailable();
        $this->assertNotSoftDeleted($default);
        $this->assertSame($default->id, $profile->refresh()->default_payment_method_id);

        $this->sendWebhook('payment-method-detached')->assertOk();
        $this->assertSoftDeleted($default);
        $this->assertSame($newest->id, $profile->refresh()->default_payment_method_id);
    }

    #[Test]
    public function the_same_detached_event_twice_changes_nothing_the_second_time(): void
    {
        $profile = BillingProfile::factory()->withDefaultPaymentMethod()->create(['stripe_id' => self::Customer]);
        $card = PaymentMethod::factory()->for($profile)->create(['provider_reference' => self::Card]);

        $this->sendWebhook('payment-method-detached')->assertOk();
        $deletedAt = $card->refresh()->deleted_at;
        $this->travel(1)->minutes();
        $this->sendWebhook('payment-method-detached')->assertOk();

        $this->assertEquals($deletedAt, $card->refresh()->deleted_at);
    }

    #[Test]
    public function the_listener_is_queued_so_stripe_gets_its_answer_before_the_event_is_processed(): void
    {
        Queue::fake([CallQueuedListener::class]);
        BillingProfile::factory()->create(['stripe_id' => self::Customer]);

        $this->sendWebhook('payment-method-attached')->assertOk();

        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === SyncStripePaymentMethods::class);
        $this->assertSame(0, PaymentMethod::query()->count());
    }

    #[Test]
    public function a_webhook_with_a_bad_signature_is_refused_and_changes_nothing(): void
    {
        BillingProfile::factory()->create(['stripe_id' => self::Customer]);
        config(['cashier.webhook.secret' => self::WebhookSecret]);

        $this->call('POST', route('cashier.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1='.str_repeat('0', 64),
        ], $this->payload('payment-method-attached'))->assertForbidden();

        $this->assertSame(0, PaymentMethod::query()->count());
    }

    /**
     * Sends a recorded event to Cashier's webhook route, signed as Stripe signs it: an HMAC-SHA256 of
     * "{timestamp}.{body}" with the endpoint's secret.
     *
     * @param  array<string, mixed>  $object  values that replace the ones in the recorded event's object
     */
    private function sendWebhook(string $fixture, array $object = []): TestResponse
    {
        config(['cashier.webhook.secret' => self::WebhookSecret]);
        $body = $this->payload($fixture, $object);
        $timestamp = time();

        return $this->call('POST', route('cashier.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", self::WebhookSecret),
        ], $body);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function payload(string $fixture, array $object = []): string
    {
        $event = json_decode(file_get_contents(module_path('Billing', "Tests/Fixtures/Stripe/{$fixture}.json")), true, flags: JSON_THROW_ON_ERROR);
        $event['data']['object'] = [...$event['data']['object'], ...$object];

        return json_encode($event, JSON_THROW_ON_ERROR);
    }
}
