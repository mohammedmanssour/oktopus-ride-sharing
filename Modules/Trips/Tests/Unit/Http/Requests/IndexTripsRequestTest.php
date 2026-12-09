<?php

namespace Modules\Trips\Tests\Unit\Http\Requests;

use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Http\Requests\IndexTripsRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class IndexTripsRequestTest extends TestCase
{
    use TestsFormRequests;

    #[Test]
    public function a_list_with_no_status_passes_validation(): void
    {
        $this->formRequest(IndexTripsRequest::class)
            ->method('get')
            ->assertAuthorized()
            ->assertValidationPassed();
    }

    #[Test]
    #[DataProvider('tripStatusesProvider')]
    public function every_trip_status_passes_validation(string $status): void
    {
        $this->formRequest(IndexTripsRequest::class)
            ->method('get', ['status' => $status])
            ->assertValidationPassed();
    }

    #[Test]
    #[TestWith(['paid'])]
    #[TestWith(['Completed'])]
    #[TestWith([null])]
    #[TestWith([['completed']])]
    public function a_status_that_is_not_a_trip_status_fails_validation(mixed $status): void
    {
        $this->formRequest(IndexTripsRequest::class)
            ->method('get', ['status' => $status])
            ->assertValidationFailed()
            ->assertValidationErrors(['status']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tripStatusesProvider(): array
    {
        return collect(TripStatus::cases())
            ->mapWithKeys(fn (TripStatus $status): array => [$status->value => [$status->value]])
            ->all();
    }
}
