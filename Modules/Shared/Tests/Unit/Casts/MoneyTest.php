<?php

namespace Modules\Shared\Tests\Unit\Casts;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Shared\Casts\Money;
use Modules\Shared\Support\Money as SupportMoney;
use Money\Currency;
use Money\Money as PHPMoney;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    #[Test]
    public function it_casts_a_null_value_to_zero_money(): void
    {
        $money = (new Money('currency'))
            ->get($this->mock(Model::class), 'amount', null, ['amount' => null, 'currency' => 'USD']);

        $this->assertSame('0', $money->getAmount());
        $this->assertSame('USD', $money->getCurrency()->getCode());
    }

    #[Test]
    public function it_reads_each_row_in_the_currency_of_its_currency_column(): void
    {
        $cast = new Money('currency');

        $aedMoney = $cast->get($this->mock(Model::class), 'amount', 100, ['amount' => 100, 'currency' => 'AED']);
        $sypMoney = $cast->get($this->mock(Model::class), 'amount', 250, ['amount' => 250, 'currency' => 'SYP']);

        $this->assertInstanceOf(SupportMoney::class, $aedMoney);
        $this->assertSame('100', $aedMoney->getAmount());
        $this->assertSame('AED', $aedMoney->getCurrency()->getCode());

        $this->assertInstanceOf(SupportMoney::class, $sypMoney);
        $this->assertSame('250', $sypMoney->getAmount());
        $this->assertSame('SYP', $sypMoney->getCurrency()->getCode());
    }

    #[Test]
    public function it_falls_back_to_the_app_currency_when_the_row_has_no_currency_column(): void
    {
        config(['app.currency' => 'EUR']);

        $withoutColumnArgument = (new Money)
            ->get($this->mock(Model::class), 'amount', 100, ['amount' => 100]);
        $withMissingColumn = (new Money('currency'))
            ->get($this->mock(Model::class), 'amount', 100, ['amount' => 100]);
        $withEmptyColumn = (new Money('currency'))
            ->get($this->mock(Model::class), 'amount', 100, ['amount' => 100, 'currency' => null]);

        $this->assertSame('EUR', $withoutColumnArgument->getCurrency()->getCode());
        $this->assertSame('EUR', $withMissingColumn->getCurrency()->getCode());
        $this->assertSame('EUR', $withEmptyColumn->getCurrency()->getCode());
    }

    #[Test]
    public function it_casts_value_back_when_possible(): void
    {
        $this->assertEquals(
            100,
            (new Money)
                ->set($this->mock(Model::class), 'amount', PHPMoney::USD(100), [])
        );

        $this->assertNull(
            (new Money)
                ->set($this->mock(Model::class), 'amount', null, [])
        );
    }

    #[Test]
    public function it_stores_money_whose_currency_matches_the_row_currency(): void
    {
        $stored = (new Money('currency'))
            ->set($this->mock(Model::class), 'amount', PHPMoney::SYP(250), ['currency' => 'SYP']);

        $this->assertSame('250', $stored);
    }

    #[Test]
    public function it_rejects_money_whose_currency_differs_from_the_row_currency(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Money('currency'))
            ->set($this->mock(Model::class), 'amount', SupportMoney::fromInt(100, new Currency('USD')), ['currency' => 'SYP']);
    }

    #[Test]
    public function it_stores_a_decimal_value_in_the_minor_units_of_the_row_currency(): void
    {
        $stored = (new Money('currency'))
            ->set($this->mock(Model::class), 'amount', '1.5', ['currency' => 'KWD']);

        $this->assertSame('1500', $stored);
    }
}
