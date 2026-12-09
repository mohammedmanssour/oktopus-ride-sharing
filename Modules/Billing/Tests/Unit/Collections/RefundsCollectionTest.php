<?php

namespace Modules\Billing\Tests\Unit\Collections;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Collections\RefundsCollection;
use Modules\Billing\Exceptions\DifferentCurrenciesException;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Refund;
use Modules\Shared\Support\Money;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RefundsCollectionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_refunds_of_a_payment_are_a_refunds_collection(): void
    {
        $this->assertInstanceOf(RefundsCollection::class, Payment::factory()->succeeded()->create()->refunds);
    }

    #[Test]
    public function total_is_the_sum_in_the_currency_of_the_first_refund(): void
    {
        $this->refund(1500, 'EUR');
        $this->refund(500, 'EUR');

        $this->assertTrue(Refund::query()->get()->total()->equals(Money::fromInt(2000, new Currency('EUR'))));
    }

    #[Test]
    public function total_of_no_refunds_is_zero(): void
    {
        $this->assertTrue((new RefundsCollection)->total()->isZero());
    }

    #[Test]
    public function total_refuses_refunds_in_two_currencies(): void
    {
        $this->refund(1500, 'EUR');
        $this->refund(500, 'USD');

        $this->expectException(DifferentCurrenciesException::class);

        Refund::query()->get()->total();
    }

    private function refund(int $minorUnits, string $currency): Refund
    {
        return Refund::factory()->create([
            'payment_id' => Payment::factory()->succeeded()->state(['currency' => $currency]),
            'currency' => $currency,
            'amount' => Money::fromInt($minorUnits, new Currency($currency)),
        ]);
    }
}
