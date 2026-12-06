<?php

namespace Modules\Drivers\Tests\Unit\Models;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DriverStatusChangeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_second_row_replacing_the_same_row_is_refused_by_the_previous_index(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        DriverStatusChange::factory()->offline()->after($online)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage(DriverStatusChange::PreviousIndex);

        DriverStatusChange::factory()->busy()->after($online)->create();
    }

    #[Test]
    public function a_second_first_row_for_one_driver_is_refused_by_the_first_row_index(): void
    {
        $first = DriverStatusChange::factory()->online()->create();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage(DriverStatusChange::FirstRowIndex);

        DriverStatusChange::factory()->offline()->create(['user_id' => $first->user_id]);
    }

    #[Test]
    public function first_rows_of_two_drivers_are_both_kept(): void
    {
        DriverStatusChange::factory()->online()->create();
        DriverStatusChange::factory()->online()->create();

        $this->assertSame(2, DriverStatusChange::query()->whereNull('previous_id')->count());
    }

    #[Test]
    public function replacing_a_row_already_replaced_gives_a_parallel_change_conflict_and_leaves_one_new_row(): void
    {
        $online = DriverStatusChange::factory()->online()->create();
        DriverStatusChange::factory()->busy()->after($online)->create();
        DB::beginTransaction();

        try {
            DriverStatusChange::replace($online->user, $online, DriverStatus::Offline);
            $this->fail('Two rows replaced one row.');
        } catch (ParallelStatusChangeException) {
            DB::rollBack();
        }

        $this->assertSame(1, DriverStatusChange::query()->where('previous_id', $online->id)->count());
    }

    #[Test]
    public function a_second_first_row_gives_a_parallel_change_conflict(): void
    {
        $first = DriverStatusChange::factory()->online()->create();
        DB::beginTransaction();

        try {
            DriverStatusChange::replace($first->user, null, DriverStatus::Online);
            $this->fail('A driver got two first rows.');
        } catch (ParallelStatusChangeException) {
            DB::rollBack();
        }

        $this->assertModelIs($first, DriverStatusChange::query()->sole());
    }

    #[Test]
    public function a_row_has_no_updated_at(): void
    {
        $row = DriverStatusChange::factory()->create();

        $this->assertArrayNotHasKey('updated_at', $row->fresh()->getAttributes());
        $this->assertNotNull($row->created_at);
    }
}
