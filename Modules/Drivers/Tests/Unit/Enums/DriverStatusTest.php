<?php

namespace Modules\Drivers\Tests\Unit\Enums;

use Modules\Drivers\Enums\DriverStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class DriverStatusTest extends TestCase
{
    #[Test]
    #[TestWith(['offline', 'online'])]
    #[TestWith(['online', 'offline'])]
    #[TestWith(['online', 'busy'])]
    #[TestWith(['busy', 'online'])]
    public function an_allowed_move_is_allowed(string $from, string $to): void
    {
        $this->assertTrue(DriverStatus::from($from)->canMoveTo(DriverStatus::from($to)));
    }

    #[Test]
    #[TestWith(['offline', 'busy'])]
    #[TestWith(['busy', 'offline'])]
    public function every_other_move_is_refused(string $from, string $to): void
    {
        $this->assertFalse(DriverStatus::from($from)->canMoveTo(DriverStatus::from($to)));
    }

    /**
     * Staying in the same status is a no-op, not a move: ChangeDriverStatus returns before it asks.
     */
    #[Test]
    #[TestWith(['offline'])]
    #[TestWith(['online'])]
    #[TestWith(['busy'])]
    public function the_same_status_is_not_a_move(string $status): void
    {
        $this->assertFalse(DriverStatus::from($status)->canMoveTo(DriverStatus::from($status)));
    }
}
