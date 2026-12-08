<?php

namespace Modules\Billing\Tests\Unit\Models;

use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Modules\Billing\Collections\PaymentsCollection;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\PaymentMethod;
use Modules\Billing\Models\Refund;
use Modules\Shared\Support\Money;
use Modules\Trips\Models\Trip;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_reads_the_amount_as_money_in_its_currency_and_the_status_as_an_enum(): void
    {
        $payment = Payment::factory()->authorized()->create(['currency' => 'EUR', 'amount' => Money::fromInt(1250, new Currency('EUR'))])->fresh();

        $this->assertTrue($payment->amount->equals(Money::fromInt(1250, new Currency('EUR'))));
        $this->assertSame(PaymentStatus::Authorized, $payment->status);
    }

    #[Test]
    public function it_refuses_an_amount_in_another_currency(): void
    {
        $payment = Payment::factory()->create(['currency' => 'EUR']);

        $this->expectException(InvalidArgumentException::class);

        $payment->amount = Money::fromInt(1250, new Currency('USD'));
    }

    #[Test]
    public function a_trip_has_its_payments_and_can_have_two(): void
    {
        $trip = Trip::factory()->create();
        $payments = Payment::factory()->count(2)->succeeded()->create(['trip_id' => $trip->id]);
        Payment::factory()->create();

        $this->assertInstanceOf(PaymentsCollection::class, $trip->payments);
        $this->assertEqualsCanonicalizing($payments->modelKeys(), $trip->payments->modelKeys());
    }

    #[Test]
    public function a_query_gives_a_payments_collection(): void
    {
        Payment::factory()->create();

        $this->assertInstanceOf(PaymentsCollection::class, Payment::query()->get());
    }

    #[Test]
    public function it_still_reads_its_card_after_the_rider_removes_the_card(): void
    {
        $payment = Payment::factory()->create();
        $card = PaymentMethod::query()->sole();

        $card->delete();

        $this->assertModelIs($card, $payment->fresh()->paymentMethod);
    }

    #[Test]
    public function it_has_its_refunds_in_the_currency_of_the_payment(): void
    {
        $payment = Payment::factory()->succeeded()->create(['currency' => 'EUR']);
        $refund = Refund::factory()->create(['payment_id' => $payment->id, 'amount' => Money::fromInt(300, new Currency('EUR'))]);

        $this->assertModelIs($refund, $payment->refunds->sole());
        $this->assertModelIs($payment, $refund->payment);
        $this->assertTrue($refund->fresh()->amount->equals(Money::fromInt(300, new Currency('EUR'))));
    }
}
