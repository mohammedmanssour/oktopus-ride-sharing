<?php

namespace Modules\Shared\Tests\Unit\Casts;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Casts\Money;
use Modules\Shared\Support\Money as SupportMoney;
use Money\Money as PHPMoney;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    #[Test]
    public function it_casts_value_to_money_object_when_possible()
    {
        $this->assertEquals(
            0,
            (new Money)
                ->get($this->mock(Model::class), 'amount', null, [])
                ->getAmount()
        );

        $money = (new Money)
            ->get($this->mock(Model::class), 'amount', 100, []);

        $this->assertInstanceOf(SupportMoney::class, $money);
        // it uses the default app currency
        $this->assertEquals(config('app.currency'), $money->getCurrency()->getCode());

        // different curreny
        $money = (new Money('eur'))
            ->get($this->mock(Model::class), 'amount', 100, []);

        $this->assertInstanceOf(SupportMoney::class, $money);
        $this->assertEquals('EUR', $money->getCurrency()->getCode());
    }

    #[Test]
    public function it_casts_value_back_when_possible()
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
}
