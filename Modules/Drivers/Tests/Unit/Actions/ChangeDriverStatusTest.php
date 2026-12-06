<?php

namespace Modules\Drivers\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Throwable;

class ChangeDriverStatusTest extends TestCase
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

        $status = ChangeDriverStatus::make()->handle($driver, DriverStatus::Online);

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

        $status = ChangeDriverStatus::make()->handle($offline->user, DriverStatus::Online);

        $row = DriverStatusChange::query()->latest('id')->first();
        $this->assertSame(3, DriverStatusChange::query()->count());
        $this->assertSame(DriverStatus::Online, $row->status);
        $this->assertSame($offline->id, $row->previous_id);
        $this->assertSame(DriverStatus::Online, $status->status);
    }

    #[Test]
    public function an_online_driver_goes_offline_with_a_row_that_replaces_the_online_row(): void
    {
        $online = DriverStatusChange::factory()->online()->create();

        $status = ChangeDriverStatus::make()->handle($online->user, DriverStatus::Offline);

        $row = DriverStatusChange::query()->where('previous_id', $online->id)->sole();
        $this->assertSame(2, DriverStatusChange::query()->count());
        $this->assertSame($online->user_id, $row->user_id);
        $this->assertSame(DriverStatus::Offline, $row->status);
        $this->assertSame(DriverStatus::Offline, $status->status);
        $this->assertSame('2027-03-10 10:00:00', $status->since->toDateTimeString());
    }

    #[Test]
    public function an_online_driver_going_online_adds_no_row_and_gets_the_current_status(): void
    {
        Carbon::setTestNow('2027-03-10 09:00:00');
        $online = DriverStatusChange::factory()->online()->create();
        Carbon::setTestNow('2027-03-10 10:00:00');

        $status = ChangeDriverStatus::make()->handle($online->user, DriverStatus::Online);

        $this->assertModelIs($online, DriverStatusChange::query()->sole());
        $this->assertSame(DriverStatus::Online, $status->status);
        $this->assertSame('2027-03-10 09:00:00', $status->since->toDateTimeString());
    }

    #[Test]
    public function an_offline_driver_going_offline_adds_no_row_and_gets_the_current_status(): void
    {
        Carbon::setTestNow('2027-03-10 09:00:00');
        $online = DriverStatusChange::factory()->online()->create();
        $offline = DriverStatusChange::factory()->offline()->after($online)->create();
        Carbon::setTestNow('2027-03-10 10:00:00');

        $status = ChangeDriverStatus::make()->handle($offline->user, DriverStatus::Offline);

        $this->assertSame(2, DriverStatusChange::query()->count());
        $this->assertSame(DriverStatus::Offline, $status->status);
        $this->assertSame('2027-03-10 09:00:00', $status->since->toDateTimeString());
    }

    #[Test]
    public function a_driver_with_no_history_going_offline_adds_no_row_and_has_no_since(): void
    {
        $status = ChangeDriverStatus::make()->handle(User::factory()->create(), DriverStatus::Offline);

        $this->assertSame(0, DriverStatusChange::query()->count());
        $this->assertSame(DriverStatus::Offline, $status->status);
        $this->assertNull($status->since);
    }

    #[Test]
    public function an_online_driver_becomes_busy_with_a_row_that_replaces_the_online_row(): void
    {
        $online = DriverStatusChange::factory()->online()->create();

        $status = ChangeDriverStatus::make()->handle($online->user, DriverStatus::Busy);

        $row = DriverStatusChange::query()->where('previous_id', $online->id)->sole();
        $this->assertSame(DriverStatus::Busy, $row->status);
        $this->assertSame(DriverStatus::Busy, $status->status);
        $this->assertModelIs($row, $online->user->currentDriverStatus);
    }

    #[Test]
    public function a_busy_driver_goes_online_with_a_row_that_replaces_the_busy_row(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();

        $status = ChangeDriverStatus::make()->handle($busy->user, DriverStatus::Online);

        $row = DriverStatusChange::query()->where('previous_id', $busy->id)->sole();
        $this->assertSame(DriverStatus::Online, $row->status);
        $this->assertSame(DriverStatus::Online, $status->status);
    }

    #[Test]
    public function a_busy_driver_becoming_busy_adds_no_row_and_gets_the_current_status(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();

        $status = ChangeDriverStatus::make()->handle($busy->user, DriverStatus::Busy);

        $this->assertModelIs($busy, DriverStatusChange::query()->sole());
        $this->assertSame(DriverStatus::Busy, $status->status);
    }

    #[Test]
    public function an_offline_driver_becoming_busy_is_refused_and_no_row_is_added(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $offline = DriverStatusChange::factory()->offline()->after($online)->create();

        $this->expectRefusal(DriverOfflineException::class, fn () => ChangeDriverStatus::make()->handle($offline->user, DriverStatus::Busy));

        $this->assertSame(2, DriverStatusChange::query()->count());
    }

    #[Test]
    public function a_driver_with_no_history_becoming_busy_is_refused_and_no_row_is_added(): void
    {
        $this->expectRefusal(DriverOfflineException::class, fn () => ChangeDriverStatus::make()->handle(User::factory()->create(), DriverStatus::Busy));

        $this->assertSame(0, DriverStatusChange::query()->count());
    }

    #[Test]
    public function a_busy_driver_going_offline_is_refused_and_no_row_is_added(): void
    {
        $busy = DriverStatusChange::factory()->busy()->create();

        $this->expectRefusal(DriverBusyException::class, fn () => ChangeDriverStatus::make()->handle($busy->user, DriverStatus::Offline));

        $this->assertModelIs($busy, DriverStatusChange::query()->sole());
    }

    #[Test]
    public function going_online_leaves_the_earlier_rows_unchanged(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $offline = DriverStatusChange::factory()->offline()->after($online)->create();
        $before = DriverStatusChange::query()->orderBy('id')->get()->map->getAttributes()->all();

        ChangeDriverStatus::make()->handle($offline->user, DriverStatus::Online);

        $after = DriverStatusChange::query()->orderBy('id')->limit(2)->get()->map->getAttributes()->all();
        $this->assertSame($before, $after);
    }

    #[Test]
    public function going_offline_leaves_the_earlier_row_unchanged(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $before = $online->fresh()->getAttributes();

        ChangeDriverStatus::make()->handle($online->user, DriverStatus::Offline);

        $this->assertSame($before, $online->fresh()->getAttributes());
    }

    #[Test]
    public function a_driver_goes_online_then_offline_on_the_same_user_object(): void
    {
        $driver = User::factory()->create();
        $driver->load('currentDriverStatus');

        $online = ChangeDriverStatus::make()->handle($driver, DriverStatus::Online);
        $status = ChangeDriverStatus::make()->handle($driver, DriverStatus::Offline);

        $offline = DriverStatusChange::query()->latest('id')->first();
        $this->assertSame(DriverStatus::Offline, $status->status);
        $this->assertSame(DriverStatus::Offline, $offline->status);
        $this->assertSame(DriverStatus::Online, DriverStatusChange::query()->find($offline->previous_id)->status);
        $this->assertSame(DriverStatus::Online, $online->status);
        $this->assertModelIs($offline, $driver->currentDriverStatus);
    }

    #[Test]
    public function going_online_when_another_change_replaces_the_same_row_first_gives_a_parallel_change_conflict(): void
    {
        $offline = DriverStatusChange::factory()->offline()->create();
        $this->insertAfterTheRead(['user_id' => $offline->user_id, 'previous_id' => $offline->id, 'status' => 'busy']);

        $this->expectRefusal(ParallelStatusChangeException::class, fn () => ChangeDriverStatus::make()->handle($offline->user, DriverStatus::Online));

        $this->rollBackToTheRaceSavepoint();
        $this->assertSame(['busy'], DriverStatusChange::query()->where('previous_id', $offline->id)->pluck('status')->map->value->all());
    }

    #[Test]
    public function going_online_when_another_first_row_appears_first_gives_a_parallel_change_conflict(): void
    {
        $driver = User::factory()->create();
        $this->insertAfterTheRead(['user_id' => $driver->id, 'previous_id' => null, 'status' => 'busy']);

        $this->expectRefusal(ParallelStatusChangeException::class, fn () => ChangeDriverStatus::make()->handle($driver, DriverStatus::Online));

        $this->rollBackToTheRaceSavepoint();
        $this->assertSame(DriverStatus::Busy, DriverStatusChange::query()->sole()->status);
    }

    #[Test]
    public function going_offline_when_another_change_replaces_the_same_row_first_gives_a_parallel_change_conflict(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        $this->insertAfterTheRead(['user_id' => $online->user_id, 'previous_id' => $online->id, 'status' => 'busy']);

        $this->expectRefusal(ParallelStatusChangeException::class, fn () => ChangeDriverStatus::make()->handle($online->user, DriverStatus::Offline));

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
