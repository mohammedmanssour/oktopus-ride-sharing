<?php

namespace Modules\Shared\Tests\Unit\Support;

use Modules\Shared\Support\Money;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    #[Test]
    public function it_creates_money_instance_from_int_with_the_current_app_currency()
    {
        $money = Money::fromInt(100);
        $this->assertEquals(100, $money->getAmount());
        $this->assertEquals(config('app.currency'), $money->getCurrency()->getCode());
    }

    #[Test]
    public function it_creates_money_instance_from_int_with_the_specified_currency()
    {
        $money = Money::fromInt(100, new Currency('USD'));
        $this->assertEquals(100, $money->getAmount());
        $this->assertEquals('USD', $money->getCurrency()->getCode());
    }

    #[Test]
    public function it_creates_money_instance_from_real_life_value_with_the_default_app_currency()
    {
        $money = Money::fromDecimal(1.5);
        $this->assertEquals(150, $money->getAmount());
        $this->assertEquals(config('app.currency'), $money->getCurrency()->getCode());
    }

    #[Test]
    public function it_creates_money_instance_from_real_life_value_with_the_specified_currency()
    {
        $money = Money::fromDecimal(1.5, new Currency('USD'));
        $this->assertEquals(150, $money->getAmount());
        $this->assertEquals('USD', $money->getCurrency()->getCode());
    }

    #[Test]
    public function it_formats_money()
    {
        $this->assertEquals(
            '$1.00',
            Money::fromInt(100)->format()
        );

        $this->assertEquals(
            '$100.00',
            Money::fromDecimal(100)->format()
        );
    }

    #[Test]
    public function it_transforms_money_object()
    {
        $money = Money::fromInt(100, new Currency('USd'));

        $data = $money->transform();
        $this->assertEquals('USD', $data['currency']);
        $this->assertEquals(100, $data['raw']);
        $this->assertEquals(1.0, $data['decimal']);
        $this->assertEquals('$1.00', $data['formatted']);
    }
}
