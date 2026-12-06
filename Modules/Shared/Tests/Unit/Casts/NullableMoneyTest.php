<?php

namespace Modules\Shared\Tests\Unit\Casts;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Casts\NullableMoney;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NullableMoneyTest extends TestCase
{
    #[Test]
    public function a_null_value_stays_null(): void
    {
        $money = (new NullableMoney('currency'))
            ->get($this->mock(Model::class), 'amount', null, ['amount' => null, 'currency' => 'USD']);

        $this->assertNull($money);
    }

    #[Test]
    public function zero_reads_as_zero_money(): void
    {
        $money = (new NullableMoney('currency'))
            ->get($this->mock(Model::class), 'amount', 0, ['amount' => 0, 'currency' => 'USD']);

        $this->assertSame('0', $money->getAmount());
        $this->assertSame('USD', $money->getCurrency()->getCode());
    }

    #[Test]
    public function an_amount_reads_in_the_currency_of_its_currency_column(): void
    {
        $money = (new NullableMoney('currency'))
            ->get($this->mock(Model::class), 'amount', 250, ['amount' => 250, 'currency' => 'AED']);

        $this->assertSame('250', $money->getAmount());
        $this->assertSame('AED', $money->getCurrency()->getCode());
    }

    #[Test]
    public function a_null_is_stored_as_null(): void
    {
        $this->assertNull((new NullableMoney('currency'))->set($this->mock(Model::class), 'amount', null, ['currency' => 'USD']));
    }
}
