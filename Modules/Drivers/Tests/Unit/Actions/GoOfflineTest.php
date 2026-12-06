<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Drivers\Actions\GoOffline;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Throwable;

class GoOfflineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function an_online_driver_goes_offline_with_a_row_that_replaces_the_online_row(): void
    {
        $online = DriverStatusChange::factory()->online()->create();

        $status = GoOffline::make()->handle($online->user);

        $row = DriverStatusChange::query()->where('previous_id', $online->id)->sole();
        $this->assertSame(2, DriverStatusChange::query()->count());
        $this->assertSame($online->user_id, $row->user_id);
        $this->assertSame(DriverStatus::Offline, $row->status);
        $this->assertSame(DriverStatus::Offline, $status->status);
        $this->assertSame('2027-03-10 10:00:00', $status->since->toDateTimeString());
    }

    #[Test]
    public function an_offline_driver_going_offline_adds_no_row_and_gets_the_current_status(): void
    {
        Carbon::setTestNow('2027-03-10 09:00:00');
        $online = DriverStatusChange::factory()->online()->create();
        $offline = DriverStatusChange::factory()->offline()->after($online)->create();
        Carbon::setTestNow('2027-03-10 10:00:00');

        $status = GoOffline::make()->handle($offline->user);

        $this->assertSame(2, DriverStatusChange::query()->count());
        $this->assertSame(DriverStatus::Offline, $status->status);
        $this->assertSame('2027-03-10 09:00:00', $status->since->toDateTimeString());
    }

    #[Test]
    public function a_driver_with_no_history_going_offline_adds_no_row_and_has_no_since(): void
    {
        $status = GoOffline::make()->handle(User::factory()->create());

        $this->assertSame(0, DriverStatusChange::query()->count());
        $this->assertSame(DriverStatus::Offline, $status->status);
        $this->assertNull($status->since);
    }

    #[Test]
    public function a_busy_driver_is_refused_and_no_row_is_added(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();

        $this->expectRefusal(DriverBusyException::class, fn () => GoOffline::make()->handle($busy->user));

        $this->assertModelIs($busy, DriverStatusChange::query()->sole());
    }

    #[Test]
    public function the_earlier_rows_are_left_unchanged(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $before = $online->fresh()->getAttributes();

        GoOffline::make()->handle($online->user);

        $this->assertSame($before, $online->fresh()->getAttributes());
    }

    #[Test]
    public function when_another_change_replaces_the_same_row_first_the_driver_gets_a_parallel_change_conflict(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $this->insertAfterTheRead(['user_id' => $online->user_id, 'previous_id' => $online->id, 'status' => 'busy']);

        $this->expectRefusal(ParallelStatusChangeException::class, fn () => GoOffline::make()->handle($online->user));

        $this->rollBackToTheRaceSavepoint();
        $this->assertSame(DriverStatus::Busy, DriverStatusChange::query()->where('previous_id', $online->id)->sole()->status);
    }

    /**
     * @param  class-string<Throwable>  $exception
     * @param  callable(): mixed  $change
     */
    private function expectRefusal(string $exception, callable $change): void
    {
        $thrown = null;

        try {
            $change();
        } catch (Throwable $caught) {
            $thrown = $caught;
        }

        $this->assertInstanceOf($exception, $thrown);
    }

    /**
     * Makes the read miss a parallel change: see GoOnlineTest::insertAfterTheRead().
     *
     * @param  array{user_id: int, previous_id: ?int, status: string}  $competitor
     */
    private function insertAfterTheRead(array $competitor): void
    {
        $inserted = false;

        DriverStatusChange::creating(function () use ($competitor, &$inserted): void {
            if ($inserted) {
                return;
            }

            $inserted = true;
            DB::table('driver_status_changes')->insert([...$competitor, 'created_at' => now()]);
            DB::beginTransaction();
        });
    }

    private function rollBackToTheRaceSavepoint(): void
    {
        DB::rollBack();
    }
}
