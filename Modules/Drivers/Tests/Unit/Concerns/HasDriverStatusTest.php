<?php

namespace Modules\Drivers\Tests\Unit\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HasDriverStatusTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_driver_with_no_history_is_offline_with_no_since(): void
    {
        $status = User::factory()->create()->driverStatus();

        $this->assertSame(DriverStatus::Offline, $status->status);
        $this->assertNull($status->since);
    }

    #[Test]
    public function the_driver_status_is_the_newest_row_and_since_is_its_time(): void
    {
        Carbon::setTestNow('2027-03-10 09:00:00');
        $online = DriverStatusChange::factory()->online()->create();
        Carbon::setTestNow('2027-03-10 10:00:00');
        $busy = DriverStatusChange::factory()->busy()->after($online)->create();
        DriverStatusChange::factory()->online()->create();

        $status = $online->user->driverStatus();

        $this->assertModelIs($busy, $online->user->latestDriverStatusChange);
        $this->assertSame(DriverStatus::Busy, $status->status);
        $this->assertSame('2027-03-10 10:00:00', $status->since->toDateTimeString());
        $this->assertSame(2, $online->user->driverStatusChanges()->count());
    }
}
