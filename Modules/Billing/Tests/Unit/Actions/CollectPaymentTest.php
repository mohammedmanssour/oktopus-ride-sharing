<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Actions\CollectPayment;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CollectPaymentTest extends TestCase
{
    use FakesPaymentProvider,
        RefreshDatabase;

    private FakePayments $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = $this->fakePaymentProvider()->payments();
    }

    #[Test]
    public function a_payment_the_provider_took_is_succeeded_with_the_providers_id(): void
    {
        $payment = CollectPayment::make()->handle(Payment::factory()->create());

        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertStringStartsWith('pi_fake_', $payment->fresh()->provider_reference_id);
        $this->assertSame([$payment->id], array_column($this->provider->paid(), 'payment'));
    }

    #[Test]
    public function a_refused_payment_is_failed(): void
    {
        $this->provider->declines('insufficient_funds');

        $payment = CollectPayment::make()->handle(Payment::factory()->create());

        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertStringStartsWith('pi_fake_', $payment->fresh()->provider_reference_id);
        $this->assertSame([], $this->provider->paid());
    }

    #[Test]
    public function a_payment_with_no_answer_stays_pending_and_throws_nothing(): void
    {
        $this->provider->timesOut();

        $payment = CollectPayment::make()->handle(Payment::factory()->create());

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertNull($payment->fresh()->provider_reference_id);
    }

    #[Test]
    public function a_second_call_after_no_answer_moves_the_money_once(): void
    {
        $this->provider->timesOut();
        $payment = CollectPayment::make()->handle(Payment::factory()->create());

        CollectPayment::make()->handle($payment);

        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertCount(1, $this->provider->paid());
    }

    #[Test]
    public function an_authorized_payment_is_succeeded_and_keeps_its_providers_id(): void
    {
        $authorized = Payment::factory()->authorized()->create();
        $providerReferenceId = $authorized->provider_reference_id;

        CollectPayment::make()->handle($authorized);

        $this->assertSame(PaymentStatus::Succeeded, $authorized->fresh()->status);
        $this->assertSame($providerReferenceId, $authorized->fresh()->provider_reference_id);
    }
}
