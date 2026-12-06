<?php

namespace Modules\Trips\Tests\Unit\Enums;

use Modules\Trips\Enums\TripStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Every pair of the six statuses: 7 allowed moves, 6 stays, and 23 refused moves.
 */
class TripStatusTest extends TestCase
{
    #[Test]
    #[TestWith(['requested', 'matched'])]
    #[TestWith(['requested', 'cancelled'])]
    #[TestWith(['matched', 'en_route'])]
    #[TestWith(['matched', 'cancelled'])]
    #[TestWith(['en_route', 'in_progress'])]
    #[TestWith(['en_route', 'cancelled'])]
    #[TestWith(['in_progress', 'completed'])]
    public function an_allowed_move_is_allowed(string $from, string $to): void
    {
        $this->assertTrue(TripStatus::from($from)->canMoveTo(TripStatus::from($to)));
    }

    #[Test]
    #[TestWith(['requested', 'en_route'])]
    #[TestWith(['requested', 'in_progress'])]
    #[TestWith(['requested', 'completed'])]
    #[TestWith(['matched', 'requested'])]
    #[TestWith(['matched', 'in_progress'])]
    #[TestWith(['matched', 'completed'])]
    #[TestWith(['en_route', 'requested'])]
    #[TestWith(['en_route', 'matched'])]
    #[TestWith(['en_route', 'completed'])]
    #[TestWith(['in_progress', 'requested'])]
    #[TestWith(['in_progress', 'matched'])]
    #[TestWith(['in_progress', 'en_route'])]
    #[TestWith(['in_progress', 'cancelled'])]
    #[TestWith(['completed', 'requested'])]
    #[TestWith(['completed', 'matched'])]
    #[TestWith(['completed', 'en_route'])]
    #[TestWith(['completed', 'in_progress'])]
    #[TestWith(['completed', 'cancelled'])]
    #[TestWith(['cancelled', 'requested'])]
    #[TestWith(['cancelled', 'matched'])]
    #[TestWith(['cancelled', 'en_route'])]
    #[TestWith(['cancelled', 'in_progress'])]
    #[TestWith(['cancelled', 'completed'])]
    public function every_other_move_is_refused(string $from, string $to): void
    {
        $this->assertFalse(TripStatus::from($from)->canMoveTo(TripStatus::from($to)));
    }

    #[Test]
    #[TestWith(['requested'])]
    #[TestWith(['matched'])]
    #[TestWith(['en_route'])]
    #[TestWith(['in_progress'])]
    #[TestWith(['completed'])]
    #[TestWith(['cancelled'])]
    public function the_same_status_is_not_a_move(string $status): void
    {
        $this->assertFalse(TripStatus::from($status)->canMoveTo(TripStatus::from($status)));
    }
}
