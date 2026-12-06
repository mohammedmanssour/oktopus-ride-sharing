<?php

namespace Modules\Drivers\Tests\Unit\Http\Requests;

use Modules\Drivers\Data\DriverPositionData;
use Modules\Drivers\Http\Requests\UpdateDriverPositionRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UpdateDriverPositionRequestTest extends TestCase
{
    use TestsFormRequests;

    /**
     * @param  array<string, mixed>  $payload
     */
    #[Test]
    #[DataProvider('validPositionsProvider')]
    public function a_position_inside_the_bounds_passes_validation(array $payload): void
    {
        $this->formRequest(UpdateDriverPositionRequest::class)
            ->put($payload)
            ->assertAuthorized()
            ->assertValidationPassed()
            ->assertValidationData(['latitude', 'longitude']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function validPositionsProvider(): array
    {
        return [
            'a position in Dubai' => [['latitude' => 25.2048, 'longitude' => 55.2708]],
            'the upper bounds' => [['latitude' => 90, 'longitude' => 180]],
            'the lower bounds' => [['latitude' => -90, 'longitude' => -180]],
            'numbers sent as strings' => [['latitude' => '25.2048', 'longitude' => '55.2708']],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $errors
     */
    #[Test]
    #[DataProvider('invalidPositionsProvider')]
    public function an_invalid_position_fails_validation(array $payload, array $errors): void
    {
        $this->formRequest(UpdateDriverPositionRequest::class)
            ->put($payload)
            ->assertValidationFailed()
            ->assertValidationErrors($errors);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidPositionsProvider(): array
    {
        return [
            'both fields missing' => [[], ['latitude', 'longitude']],
            'a latitude above 90' => [['latitude' => 90.0000001, 'longitude' => 55.2708], ['latitude']],
            'a latitude below -90' => [['latitude' => -90.0000001, 'longitude' => 55.2708], ['latitude']],
            'a longitude above 180' => [['latitude' => 25.2048, 'longitude' => 180.0000001], ['longitude']],
            'a longitude below -180' => [['latitude' => 25.2048, 'longitude' => -180.0000001], ['longitude']],
            'a latitude that is not a number' => [['latitude' => 'north', 'longitude' => 55.2708], ['latitude']],
            'a longitude that is not a number' => [['latitude' => 25.2048, 'longitude' => 'east'], ['longitude']],
        ];
    }

    #[Test]
    public function it_maps_to_driver_position_data_with_float_coordinates(): void
    {
        $data = $this->formRequest(UpdateDriverPositionRequest::class)
            ->put(['latitude' => '25.2048', 'longitude' => -55])
            ->assertValidationPassed()
            ->formRequest()
            ->toDTO();

        $this->assertInstanceOf(DriverPositionData::class, $data);
        $this->assertSame(25.2048, $data->latitude);
        $this->assertSame(-55.0, $data->longitude);
    }
}
