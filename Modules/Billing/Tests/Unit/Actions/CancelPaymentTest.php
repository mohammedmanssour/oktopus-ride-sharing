<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Actions\CancelPayment;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CancelPaymentTest extends TestCase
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
    public function an_authorized_payment_the_provider_gave_back_is_released(): void
    {
        $payment = Payment::factory()->authorized()->create();
        $providerReferenceId = $payment->provider_reference_id;

        CancelPayment::make()->handle($payment);

        $this->assertSame(PaymentStatus::Released, $payment->fresh()->status);
        $this->assertSame($providerReferenceId, $payment->fresh()->provider_reference_id);
        $this->assertSame([$payment->id], array_column($this->provider->cancelled(), 'payment'));
    }

    #[Test]
    public function a_cancel_the_provider_refuses_leaves_the_payment_authorized_and_throws_nothing(): void
    {
        $payment = Payment::factory()->authorized()->create();
        $this->provider->declines('payment_intent_unexpected_state');

        CancelPayment::make()->handle($payment);

        $this->assertSame(PaymentStatus::Authorized, $payment->fresh()->status);
    }

    #[Test]
    public function a_cancel_with_no_answer_leaves_the_payment_authorized_and_a_second_call_releases_it(): void
    {
        $payment = Payment::factory()->authorized()->create();
        $this->provider->timesOut();

        CancelPayment::make()->handle($payment);
        $this->assertSame(PaymentStatus::Authorized, $payment->fresh()->status);

        CancelPayment::make()->handle($payment);
        $this->assertSame(PaymentStatus::Released, $payment->fresh()->status);
        $this->assertCount(1, $this->provider->cancelled());
    }

    #[Test]
    #[TestWith([PaymentStatus::Pending])]
    #[TestWith([PaymentStatus::Cancelled])]
    #[TestWith([PaymentStatus::Succeeded])]
    #[TestWith([PaymentStatus::Released])]
    #[TestWith([PaymentStatus::Failed])]
    public function a_payment_that_is_not_authorized_stays_as_it_is_and_the_provider_is_not_called(PaymentStatus $status): void
    {
        $payment = Payment::factory()->create(['status' => $status]);

        CancelPayment::make()->handle($payment);

        $this->assertSame($status, $payment->fresh()->status);
        $this->assertSame(0, $this->provider->callCount());
    }
}
