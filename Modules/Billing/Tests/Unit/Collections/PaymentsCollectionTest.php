<?php

namespace Modules\Billing\Tests\Unit\Collections;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Collections\PaymentsCollection;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Exceptions\DifferentCurrenciesException;
use Modules\Billing\Models\Payment;
use Modules\Shared\Support\Money;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentsCollectionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function succeeded_keeps_only_the_succeeded_payments(): void
    {
        $succeeded = Payment::factory()->succeeded()->create();
        Payment::factory()->authorized()->create();
        Payment::factory()->released()->create();
        Payment::factory()->failed()->create();
        Payment::factory()->create(['status' => PaymentStatus::Pending]);

        $this->assertModelIs($succeeded, Payment::query()->get()->succeeded()->sole());
    }

    #[Test]
    public function has_failed_payments_is_true_only_with_a_failed_payment(): void
    {
        Payment::factory()->succeeded()->create();
        Payment::factory()->cancelled()->create();
        $this->assertFalse(Payment::query()->get()->hasFailedPayments());

        Payment::factory()->failed()->create();
        $this->assertTrue(Payment::query()->get()->hasFailedPayments());
    }

    #[Test]
    public function total_is_the_sum_in_the_currency_of_the_first_payment(): void
    {
        $this->payment(1500, 'EUR');
        $this->payment(500, 'EUR');

        $this->assertTrue(Payment::query()->get()->total()->equals(Money::fromInt(2000, new Currency('EUR'))));
    }

    #[Test]
    public function total_of_no_payments_is_zero(): void
    {
        $this->assertTrue((new PaymentsCollection)->total()->isZero());
    }

    #[Test]
    public function total_refuses_payments_in_two_currencies(): void
    {
        $this->payment(1500, 'EUR');
        $this->payment(500, 'USD');

        $this->expectException(DifferentCurrenciesException::class);

        Payment::query()->get()->total();
    }

    #[Test]
    public function ensure_same_currency_gives_the_collection_back_for_one_currency(): void
    {
        $this->payment(1500, 'EUR');
        $this->payment(500, 'EUR');
        $payments = Payment::query()->get();

        $this->assertSame($payments, $payments->ensureSameCurrency());
    }

    #[Test]
    public function ensure_same_currency_refuses_two_currencies(): void
    {
        $this->payment(1500, 'EUR');
        $this->payment(500, 'USD');

        $this->expectException(DifferentCurrenciesException::class);

        Payment::query()->get()->ensureSameCurrency();
    }

    private function payment(int $minorUnits, string $currency): Payment
    {
        return Payment::factory()->succeeded()->create([
            'currency' => $currency,
            'amount' => Money::fromInt($minorUnits, new Currency($currency)),
        ]);
    }
}
