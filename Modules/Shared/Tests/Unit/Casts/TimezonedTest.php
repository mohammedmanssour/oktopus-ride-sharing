<?php

namespace Modules\Shared\Tests\Unit\Casts;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Mockery\MockInterface;
use Modules\Shared\Casts\Timezoned;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TimezonedTest extends TestCase
{
    #[Test]
    public function it_handle_null_values_when_casting()
    {
        $this->assertNull(
            (new Timezoned)
                ->get($this->mock(Model::class), 'done_at', null, [])
        );

        $this->assertNull(
            (new Timezoned)
                ->set($this->mock(Model::class), 'done_at', null, [])
        );
    }

    #[Test]
    public function it_casts_incoming_value_and_set_timezone()
    {
        $model = $this->mock(Model::class, function (MockInterface $mock) {
            $mock->shouldReceive('getTimezone')->once()->andReturn('Asia/Dubai');
        });

        $timezoned = (new Timezoned)
            ->get($model, 'done_at', '2023-01-01 20:00:00', []);

        $this->assertEquals('Asia/Dubai', $timezoned->tz);
        $this->assertEquals('2023-01-02 00:00:00', $timezoned->toDateTimeString());
    }

    #[Test]
    public function it_converts_incoming_carbon_instances_to_app_timezone()
    {
        $utc = (new Timezoned)
            ->set(
                $this->mock(Model::class),
                'done_at',
                Carbon::parse('2023-01-02 00:00:00', 'Asia/Dubai'),
                []
            );

        $this->assertEquals('2023-01-01 20:00:00', $utc);
    }

    #[Test]
    public function it_converts_incoming_non_carbon_instances_to_app_timezone()
    {
        $model = $this->mock(Model::class, function (MockInterface $mock) {
            $mock->shouldReceive('getTimezone')->once()->andReturn('Asia/Dubai');
        });

        $utc = (new Timezoned)
            ->set(
                $model,
                'done_at',
                '2023-01-02 00:00:00',
                []
            );

        $this->assertEquals('2023-01-01 20:00:00', $utc);
    }
}
