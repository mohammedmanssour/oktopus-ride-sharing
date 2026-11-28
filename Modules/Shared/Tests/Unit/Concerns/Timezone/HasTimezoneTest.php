<?php

namespace Modules\Shared\Tests\Unit\Concerns\Timezone;

use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use Modules\Shared\Tests\Unit\Fixtures\Timezone\HasTimezone;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HasTimezoneTest extends TestCase
{
    #[Test]
    public function it_uses_the_specified_timezone()
    {
        $this->trait()->timezone = 'Asia/Dubai';
        $this->assertEquals('Asia/Dubai', $this->trait()->getTimezone());
    }

    #[Test]
    public function it_uses_the_default_timezone()
    {
        $this->assertEquals(config('app.timezone'), $this->trait()->getTimezone());
    }

    #[Test]
    public function it_gets_the_start_of_day_for_the_specified_timezone()
    {
        $this->trait()->shouldReceive('getTimezone')->once()->andReturn('Asia/Dubai');
        Carbon::setTestNow('2023-01-01 23:00:00');

        $startOfDay = $this->trait()->startOfDay();
        $this->assertEquals('Asia/Dubai', $startOfDay->tz);
        $this->assertEquals('2023-01-02 00:00:00', $startOfDay->toDateTimeString());
    }

    #[Test]
    public function it_gets_the_end_of_day_for_the_specified_timezone()
    {
        $this->trait()->shouldReceive('getTimezone')->once()->andReturn('Asia/Dubai');
        Carbon::setTestNow('2023-01-01 23:00:00');

        $endOfDay = $this->trait()->endOfDay();
        $this->assertEquals('Asia/Dubai', $endOfDay->tz);
        $this->assertEquals('2023-01-02 23:59:59', $endOfDay->toDateTimeString());
        $this->assertEquals('2023-01-02 19:59:59', $endOfDay->useAppTimezone()->toDateTimeString());
    }

    public function trait(): MockInterface|HasTimezone
    {
        return once(
            fn () => $this->partialMock(HasTimezone::class)
        );
    }
}
