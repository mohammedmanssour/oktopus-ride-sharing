<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Actions\RecordDriverPosition;
use Modules\Drivers\Data\DriverPositionData;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Models\DriverPosition;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RecordDriverPositionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function an_online_driver_gets_one_position_row_at_the_server_time(): void
    {
        $online = DriverStatusChange::factory()->online()->create();

        $position = RecordDriverPosition::make()->handle($online->user, $this->position(25.2048, 55.2708));

        $row = DriverPosition::query()->sole();
        $this->assertSame($online->user_id, $row->user_id);
        $this->assertSame(25.2048, $row->latitude);
        $this->assertSame(55.2708, $row->longitude);
        $this->assertSame('2027-03-10 10:00:00', $row->created_at->toDateTimeString());
        $this->assertModelIs($row, $position);
    }

    #[Test]
    public function a_busy_driver_gets_their_position_recorded(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();

        RecordDriverPosition::make()->handle($busy->user, $this->position(25.2048, 55.2708));

        $this->assertSame($busy->user_id, DriverPosition::query()->sole()->user_id);
    }

    #[Test]
    public function a_new_position_adds_a_row_and_leaves_the_older_rows_unchanged(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $older = DriverPosition::factory()->for($online->user)->create(['latitude' => 25.2048, 'created_at' => '2027-03-10 09:59:00']);

        $newest = RecordDriverPosition::make()->handle($online->user, $this->position(-33.8688, 151.2093));

        $this->assertSame(2, $online->user->driverPositions()->count());
        $this->assertSame(25.2048, $older->fresh()->latitude);
        $this->assertSame('2027-03-10 09:59:00', $older->fresh()->created_at->toDateTimeString());
        $this->assertModelIs($newest, $online->user->currentDriverPosition()->first());
    }

    #[Test]
    public function an_offline_driver_is_refused_and_their_old_position_stays(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        DriverStatusChange::factory()->offline()->after($online)->create();
        DriverPosition::factory()->for($online->user)->create(['latitude' => 25.2048, 'created_at' => '2027-03-10 09:00:00']);

        try {
            RecordDriverPosition::make()->handle($online->user, $this->position(-33.8688, 151.2093));
            $this->fail('An offline driver sent a position.');
        } catch (DriverOfflineException) {
            $this->assertSame(25.2048, DriverPosition::query()->sole()->latitude);
        }
    }

    #[Test]
    public function a_driver_with_no_status_history_is_offline_and_refused(): void
    {
        $this->expectException(DriverOfflineException::class);

        RecordDriverPosition::make()->handle(User::factory()->create(), $this->position(25.2048, 55.2708));
    }

    private function position(float $latitude, float $longitude): DriverPositionData
    {
        return DriverPositionData::fromArray(['latitude' => $latitude, 'longitude' => $longitude]);
    }
}
