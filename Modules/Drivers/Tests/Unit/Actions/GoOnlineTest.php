<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Drivers\Actions\GoOnline;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GoOnlineTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_offline_driver_goes_online(): void
    {
        $driver = User::factory()->create();

        $status = GoOnline::make()->handle($driver);

        $this->assertSame(DriverStatus::Online, $status->status);
        $this->assertSame(DriverStatus::Online, DriverStatusChange::query()->sole()->status);
    }

    /**
     * DriverStatus allows busy → online, but only the end of the trip makes that move.
     */
    #[Test]
    public function a_busy_driver_is_refused_and_no_row_is_added(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();

        try {
            GoOnline::make()->handle($busy->user);
            $this->fail('A busy driver went online.');
        } catch (DriverBusyException) {
            $this->assertModelIs($busy, DriverStatusChange::query()->sole());
        }
    }
}
