<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Actions\RefundPayment;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\PaymentNotRefundableException;
use Modules\Billing\Exceptions\RefundExceedsPaymentException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Modules\Billing\Payments\FakePayments;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Shared\Support\Money;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RefundPaymentTest extends TestCase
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
    public function a_full_refund_writes_one_refund_with_the_providers_id(): void
    {
        $payment = $this->succeededPayment(2000);

        $refund = RefundPayment::make()->handle($payment, $this->money(2000));

        $this->assertModelIs($refund, Refund::query()->sole());
        $this->assertSame($payment->id, $refund->payment_id);
        $this->assertSame($payment->currency, $refund->currency);
        $this->assertTrue($refund->amount->equals($this->money(2000)));
        $this->assertStringStartsWith('re_fake_', $refund->provider_reference_id);
        $this->assertSame([['payment' => $payment->id, 'amount' => '2000', 'currency' => 'AED']], $this->provider->refunded());
    }

    #[Test]
    public function part_refunds_are_accepted_up_to_the_amount_of_the_payment(): void
    {
        $payment = $this->succeededPayment(2000);

        RefundPayment::make()->handle($payment, $this->money(1500));
        RefundPayment::make()->handle($payment, $this->money(500));

        $this->assertSame(2, Refund::query()->count());
        $this->assertTrue($payment->fresh()->getRefundedAmount()->equals($this->money(2000)));
    }

    #[Test]
    public function a_refund_of_120_percent_is_refused_and_writes_no_row(): void
    {
        $payment = $this->succeededPayment(2000);

        try {
            RefundPayment::make()->handle($payment, $this->money(2400));
            $this->fail('The action did not throw.');
        } catch (RefundExceedsPaymentException) {
            $this->assertSame(0, Refund::query()->count());
            $this->assertSame(0, $this->provider->callCount());
        }
    }

    #[Test]
    public function a_refund_above_what_the_payment_has_left_is_refused(): void
    {
        $payment = $this->succeededPayment(2000);
        RefundPayment::make()->handle($payment, $this->money(1500));

        try {
            RefundPayment::make()->handle($payment, $this->money(501));
            $this->fail('The action did not throw.');
        } catch (RefundExceedsPaymentException) {
            $this->assertSame(1, Refund::query()->count());
            $this->assertCount(1, $this->provider->refunded());
        }
    }

    /**
     * The payment model was loaded before the first refund, so its loaded refunds are out of date.
     */
    #[Test]
    public function the_total_is_read_from_the_table_and_not_from_a_payment_loaded_earlier(): void
    {
        $payment = $this->succeededPayment(2000);
        $payment->load('refunds');
        Refund::factory()->for($payment)->create(['amount' => $this->money(2000)]);

        $this->expectException(RefundExceedsPaymentException::class);

        RefundPayment::make()->handle($payment, $this->money(1));
    }

    #[Test]
    #[TestWith(['pending'])]
    #[TestWith(['authorized'])]
    #[TestWith(['released'])]
    #[TestWith(['failed'])]
    #[TestWith(['cancelled'])]
    public function a_payment_that_is_not_succeeded_is_refused(string $status): void
    {
        $payment = Payment::factory()->create(['status' => PaymentStatus::from($status)]);

        try {
            RefundPayment::make()->handle($payment, Money::fromInt(1, new Currency($payment->currency)));
            $this->fail('The action did not throw.');
        } catch (PaymentNotRefundableException) {
            $this->assertSame(0, Refund::query()->count());
            $this->assertSame(0, $this->provider->callCount());
        }
    }

    #[Test]
    public function a_refund_the_provider_refuses_is_deleted_and_leaves_the_amount_free(): void
    {
        $payment = $this->succeededPayment(2000);
        $this->provider->declines('charge_disputed');

        $refund = RefundPayment::make()->handle($payment, $this->money(2000));

        $this->assertFalse($refund->exists);
        $this->assertSame(0, Refund::query()->count());

        RefundPayment::make()->handle($payment, $this->money(2000));
        $this->assertSame(1, Refund::query()->count());
    }

    #[Test]
    public function a_refund_with_no_answer_stays_with_no_providers_id_and_counts_in_the_total(): void
    {
        $payment = $this->succeededPayment(2000);
        $this->provider->timesOut();

        $refund = RefundPayment::make()->handle($payment, $this->money(2000));

        $this->assertNull($refund->fresh()->provider_reference_id);

        $this->expectException(RefundExceedsPaymentException::class);
        RefundPayment::make()->handle($payment, $this->money(1));
    }

    #[Test]
    public function a_refund_with_no_answer_that_is_confirmed_again_moves_the_money_once(): void
    {
        $payment = $this->succeededPayment(2000);
        $this->provider->timesOut();
        $refund = RefundPayment::make()->handle($payment, $this->money(2000));

        $refund->confirm();

        $this->assertStringStartsWith('re_fake_', $refund->fresh()->provider_reference_id);
        $this->assertCount(1, $this->provider->refunded());
    }

    #[Test]
    public function inside_a_transaction_the_provider_waits_for_the_commit(): void
    {
        $payment = $this->succeededPayment(2000);

        DB::transaction(function () use ($payment): void {
            RefundPayment::make()->handle($payment, $this->money(2000));

            $this->assertSame(0, $this->provider->callCount());
        });

        $this->assertCount(1, $this->provider->refunded());
        $this->assertNotNull(Refund::query()->sole()->provider_reference_id);
    }

    #[Test]
    public function a_rollback_sends_nothing_to_the_provider_and_leaves_no_refund(): void
    {
        $payment = $this->succeededPayment(2000);

        DB::beginTransaction();
        RefundPayment::make()->handle($payment, $this->money(2000));
        DB::rollBack();

        $this->assertSame(0, $this->provider->callCount());
        $this->assertSame(0, Refund::query()->count());
    }

    private function succeededPayment(int $minorUnits): Payment
    {
        return Payment::factory()->succeeded()->create(['currency' => 'AED', 'amount' => $this->money($minorUnits)]);
    }

    private function money(int $minorUnits): Money
    {
        return Money::fromInt($minorUnits, new Currency('AED'));
    }
}
