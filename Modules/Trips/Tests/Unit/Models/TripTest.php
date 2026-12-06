<?php

namespace Modules\Trips\Tests\Unit\Models;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Models\Trip;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TripTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[TestWith(['requested', 'requested'])]
    #[TestWith(['requested', 'matched'])]
    #[TestWith(['matched', 'enRoute'])]
    #[TestWith(['enRoute', 'inProgress'])]
    public function a_second_open_trip_for_one_rider_is_refused_by_the_open_rider_index(string $first, string $second): void
    {
        $rider = User::factory()->create();
        Trip::factory()->for($rider, 'rider')->{$first}()->create();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage(Trip::OpenRiderIndex);

        Trip::factory()->for($rider, 'rider')->{$second}()->create();
    }

    #[Test]
    public function closed_trips_do_not_count_against_the_open_rider_index(): void
    {
        $rider = User::factory()->create();
        Trip::factory()->for($rider, 'rider')->completed()->create();
        Trip::factory()->for($rider, 'rider')->cancelled()->create();
        Trip::factory()->for($rider, 'rider')->cancelled()->create();

        Trip::factory()->for($rider, 'rider')->requested()->create();

        $this->assertSame(4, $rider->trips()->count());
    }

    #[Test]
    public function the_status_scope_keeps_only_trips_at_that_status(): void
    {
        $requested = Trip::factory()->requested()->create();
        Trip::factory()->matched()->create();
        Trip::factory()->cancelled()->create();

        $this->assertModelIs($requested, Trip::query()->status(TripStatus::Requested)->sole());
    }
}
