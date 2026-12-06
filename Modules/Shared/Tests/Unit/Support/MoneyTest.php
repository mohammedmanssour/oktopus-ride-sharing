<?php

namespace Modules\Shared\Tests\Unit\Support;

use Modules\Shared\Support\Money;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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
    #[TestWith(['0.5', 5, 3])]
    #[TestWith(['0.5', 7, 4])]
    #[TestWith(['0.4', 6, 2])]
    #[TestWith([2, 7, 14])]
    public function it_multiplies_by_a_ratio_rounded_half_up_and_keeps_the_currency(int|string $ratio, int $amount, int $expectedAmount): void
    {
        $result = Money::fromInt($amount, new Currency('USD'))->multiplyByRatio($ratio);

        $this->assertInstanceOf(Money::class, $result);
        $this->assertSame((string) $expectedAmount, $result->getAmount());
        $this->assertSame('USD', $result->getCurrency()->getCode());
    }

    #[Test]
    public function a_forwarded_call_takes_shared_money_as_its_argument_and_gives_back_shared_money(): void
    {
        $usd = new Currency('USD');
        $five = Money::fromInt(500, $usd);
        $two = Money::fromInt(200, $usd);

        $sum = $five->add($two);
        $this->assertInstanceOf(Money::class, $sum);
        $this->assertSame('700', $sum->getAmount());
        $this->assertTrue($two->lessThan($five));
    }

    #[Test]
    public function max_gives_back_shared_money_whichever_value_wins(): void
    {
        $usd = new Currency('USD');
        $five = Money::fromInt(500, $usd);
        $two = Money::fromInt(200, $usd);

        $this->assertInstanceOf(Money::class, $two->max($two, $five));
        $this->assertSame('500', $two->max($two, $five)->getAmount());
        $this->assertInstanceOf(Money::class, $five->max($five, $two));
        $this->assertSame('500', $five->max($five, $two)->getAmount());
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
