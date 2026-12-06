<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Drivers\Actions\GoOnline;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GoOnlineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-10 10:00:00');
    }

    #[Test]
    public function a_driver_with_no_history_goes_online_with_a_first_row(): void
    {
        $driver = User::factory()->create();

        $status = GoOnline::make()->handle($driver);

        $row = DriverStatusChange::query()->sole();
        $this->assertSame($driver->id, $row->user_id);
        $this->assertSame(DriverStatus::Online, $row->status);
        $this->assertNull($row->previous_id);
        $this->assertSame(DriverStatus::Online, $status->status);
        $this->assertSame('2027-03-10 10:00:00', $status->since->toDateTimeString());
    }

    #[Test]
    public function an_offline_driver_goes_online_with_a_row_that_replaces_the_offline_row(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $offline = DriverStatusChange::factory()->offline()->after($online)->create();

        $status = GoOnline::make()->handle($offline->user);

        $row = DriverStatusChange::query()->latest('id')->first();
        $this->assertSame(3, DriverStatusChange::query()->count());
        $this->assertSame(DriverStatus::Online, $row->status);
        $this->assertSame($offline->id, $row->previous_id);
        $this->assertSame(DriverStatus::Online, $status->status);
    }

    #[Test]
    public function an_online_driver_going_online_adds_no_row_and_gets_the_current_status(): void
    {
        Carbon::setTestNow('2027-03-10 09:00:00');
        $online = DriverStatusChange::factory()->online()->create();
        Carbon::setTestNow('2027-03-10 10:00:00');

        $status = GoOnline::make()->handle($online->user);

        $this->assertModelIs($online, DriverStatusChange::query()->sole());
        $this->assertSame(DriverStatus::Online, $status->status);
        $this->assertSame('2027-03-10 09:00:00', $status->since->toDateTimeString());
    }

    #[Test]
    public function a_busy_driver_is_refused_and_no_row_is_added(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();

        try {
            GoOnline::make()->handle($busy->user);
            $this->fail('A busy driver went online.');
        } catch (DriverBusyException) {
        }

        $this->assertModelIs($busy, DriverStatusChange::query()->sole());
    }

    #[Test]
    public function the_earlier_rows_are_left_unchanged(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $offline = DriverStatusChange::factory()->offline()->after($online)->create();
        $before = DriverStatusChange::query()->orderBy('id')->get()->map->getAttributes()->all();

        GoOnline::make()->handle($offline->user);

        $after = DriverStatusChange::query()->orderBy('id')->limit(2)->get()->map->getAttributes()->all();
        $this->assertSame($before, $after);
    }

    #[Test]
    public function when_another_change_replaces_the_same_row_first_the_driver_gets_a_parallel_change_conflict(): void
    {
        $offline = DriverStatusChange::factory()->offline()->create();
        $this->insertAfterTheRead(['user_id' => $offline->user_id, 'previous_id' => $offline->id, 'status' => 'busy']);

        $this->expectRefusal(ParallelStatusChangeException::class, fn () => GoOnline::make()->handle($offline->user));

        $this->rollBackToTheRaceSavepoint();
        $this->assertSame(['busy'], DriverStatusChange::query()->where('previous_id', $offline->id)->pluck('status')->map->value->all());
    }

    #[Test]
    public function when_another_first_row_appears_first_the_driver_gets_a_parallel_change_conflict(): void
    {
        $driver = User::factory()->create();
        $this->insertAfterTheRead(['user_id' => $driver->id, 'previous_id' => null, 'status' => 'busy']);

        $this->expectRefusal(ParallelStatusChangeException::class, fn () => GoOnline::make()->handle($driver));

        $this->rollBackToTheRaceSavepoint();
        $this->assertSame(DriverStatus::Busy, DriverStatusChange::query()->sole()->status);
    }

    /**
     * @param  class-string<\Throwable>  $exception
     * @param  callable(): mixed  $change
     */
    private function expectRefusal(string $exception, callable $change): void
    {
        $thrown = null;

        try {
            $change();
        } catch (\Throwable $caught) {
            $thrown = $caught;
        }

        $this->assertInstanceOf($exception, $thrown);
    }

    /**
     * Makes the read miss a parallel change: when the action inserts its row, after it read the
     * newest row, a competing row is inserted first, as a parallel request would.
     *
     * Then it opens a savepoint, because a failed statement aborts the Postgres transaction
     * RefreshDatabase wraps the test in. rollBackToTheRaceSavepoint() rolls back to it after
     * the action, so the competing row stays and the test can query again.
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
