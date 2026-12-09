<?php

namespace Modules\Billing\Tests\Unit\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Exceptions\PaymentRefusedException;
use Modules\Billing\Facades\Billing;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FakePaymentsTest extends TestCase
{
    use FakesPaymentProvider,
        RefreshDatabase;

    #[Test]
    public function the_billing_facade_gives_the_fake_payments(): void
    {
        $fake = $this->fakePaymentProvider();

        $this->assertSame($fake->payments(), Billing::payments());
    }

    #[Test]
    public function it_records_each_request_that_did_its_work(): void
    {
        $fake = new FakePayments;
        $authorized = Payment::factory()->create();
        $paid = Payment::factory()->create();

        $providerReferenceId = $fake->authorize($authorized);
        $fake->pay($paid);
        $authorized->provider_reference_id = $providerReferenceId;
        $fake->release($authorized);

        $this->assertStringStartsWith('pi_fake_', $providerReferenceId);
        $this->assertSame([$authorized->id], array_column($fake->authorized(), 'payment'));
        $this->assertSame([$paid->id], array_column($fake->paid(), 'payment'));
        $this->assertSame([$authorized->id], array_column($fake->released(), 'payment'));
        $this->assertSame($paid->amount->getAmount(), $fake->paid()[0]['amount']);
        $this->assertSame($paid->currency, $fake->paid()[0]['currency']);
    }

    #[Test]
    public function the_payment_of_an_authorized_payment_keeps_its_provider_reference_id(): void
    {
        $payment = Payment::factory()->authorized()->create();

        $this->assertSame($payment->provider_reference_id, (new FakePayments)->pay($payment));
    }

    #[Test]
    public function a_second_request_for_the_same_payment_moves_no_more_money(): void
    {
        $fake = new FakePayments;
        $payment = Payment::factory()->create();

        $first = $fake->pay($payment);
        $second = $fake->pay($payment);

        $this->assertSame($first, $second);
        $this->assertCount(1, $fake->paid());
        $this->assertSame(2, $fake->callCount());
    }

    #[Test]
    public function a_decline_refuses_the_next_request_only_and_moves_no_money(): void
    {
        $fake = (new FakePayments)->declines('insufficient_funds');
        $declined = Payment::factory()->create();

        try {
            $fake->pay($declined);
            $this->fail('The payment was not refused.');
        } catch (PaymentRefusedException $refusal) {
            $this->assertSame('insufficient_funds', $refusal->failureCode);
        }

        $fake->pay(Payment::factory()->create());

        $this->assertCount(1, $fake->paid());
        $this->assertNotContains($declined->id, array_column($fake->paid(), 'payment'));
    }

    #[Test]
    public function a_refund_is_recorded_with_its_payment_and_a_second_request_moves_no_more_money(): void
    {
        $fake = new FakePayments;
        $refund = Refund::factory()->create(['provider_reference_id' => null]);

        $first = $fake->refund($refund);
        $second = $fake->refund($refund);

        $this->assertStringStartsWith('re_fake_', $first);
        $this->assertSame($first, $second);
        $this->assertSame([['payment' => $refund->payment_id, 'amount' => $refund->amount->getAmount(), 'currency' => $refund->currency]], $fake->refunded());
    }

    #[Test]
    public function a_decline_refuses_the_next_refund_and_a_timeout_loses_its_answer(): void
    {
        $fake = (new FakePayments)->declines('charge_already_refunded');
        $refused = Refund::factory()->create(['provider_reference_id' => null]);

        try {
            $fake->refund($refused);
            $this->fail('The refund was not refused.');
        } catch (PaymentRefusedException $refusal) {
            $this->assertSame('charge_already_refunded', $refusal->failureCode);
            $this->assertSame([], $fake->refunded());
        }

        $lost = Refund::factory()->create(['provider_reference_id' => null]);
        $fake->timesOut();

        try {
            $fake->refund($lost);
            $this->fail('The answer was not lost.');
        } catch (PaymentProviderUnavailableException) {
            $this->assertCount(1, $fake->refunded());
        }

        $this->assertStringStartsWith('re_fake_', $fake->refund($lost));
        $this->assertCount(1, $fake->refunded());
    }

    #[Test]
    public function a_timeout_loses_the_answer_after_the_money_moved_and_a_retry_gets_the_success(): void
    {
        $fake = (new FakePayments)->timesOut();
        $payment = Payment::factory()->create();

        try {
            $fake->pay($payment);
            $this->fail('The answer was not lost.');
        } catch (PaymentProviderUnavailableException) {
            $this->assertCount(1, $fake->paid());
        }

        $this->assertStringStartsWith('pi_fake_', $fake->pay($payment));
        $this->assertCount(1, $fake->paid());
    }
}
