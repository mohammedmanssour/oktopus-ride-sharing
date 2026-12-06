<?php

namespace Modules\Trips\Tests\Unit\Http\Requests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Modules\Cities\Models\City;
use Modules\Shared\Support\Point;
use Modules\Trips\Data\TripRequestData;
use Modules\Trips\Http\Requests\StoreTripRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StoreTripRequestTest extends TestCase
{
    use RefreshDatabase,
        TestsFormRequests;

    #[Test]
    public function a_trip_with_a_known_city_and_two_points_passes_validation(): void
    {
        $this->formRequest(StoreTripRequest::class)
            ->post($this->payload())
            ->assertAuthorized()
            ->assertValidationPassed();
    }

    #[Test]
    public function the_coordinate_bounds_pass_validation(): void
    {
        $this->formRequest(StoreTripRequest::class)
            ->post($this->payload([
                'pickup' => ['latitude' => 90, 'longitude' => 180],
                'dropoff' => ['latitude' => -90, 'longitude' => -180],
            ]))
            ->assertValidationPassed();
    }

    /**
     * @param  array<string, mixed>  $overrides  dot keys; a null value removes the key
     * @param  list<string>  $errors
     */
    #[Test]
    #[DataProvider('invalidTripsProvider')]
    public function an_invalid_trip_fails_validation(array $overrides, array $errors): void
    {
        $payload = $this->payload();

        foreach ($overrides as $key => $value) {
            is_null($value) ? Arr::forget($payload, $key) : Arr::set($payload, $key, $value);
        }

        $this->formRequest(StoreTripRequest::class)
            ->post($payload)
            ->assertValidationFailed()
            ->assertValidationErrors($errors);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidTripsProvider(): array
    {
        return [
            'no city' => [['city_id' => null], ['city_id']],
            'an unknown city' => [['city_id' => 999_999], ['city_id']],
            'no pickup point' => [['pickup' => null], ['pickup.latitude', 'pickup.longitude']],
            'no drop-off point' => [['dropoff' => null], ['dropoff.latitude', 'dropoff.longitude']],
            'a pickup latitude above 90' => [['pickup.latitude' => 90.0000001], ['pickup.latitude']],
            'a drop-off latitude below -90' => [['dropoff.latitude' => -90.0000001], ['dropoff.latitude']],
            'a pickup longitude below -180' => [['pickup.longitude' => -180.0000001], ['pickup.longitude']],
            'a drop-off longitude above 180' => [['dropoff.longitude' => 180.0000001], ['dropoff.longitude']],
            'a latitude that is not a number' => [['pickup.latitude' => 'north'], ['pickup.latitude']],
        ];
    }

    #[Test]
    public function it_maps_to_trip_request_data_with_float_points(): void
    {
        $city = City::factory()->create();

        $data = $this->formRequest(StoreTripRequest::class)
            ->post([
                'city_id' => (string) $city->id,
                'pickup' => ['latitude' => '25.2048', 'longitude' => 55],
                'dropoff' => ['latitude' => 25.1972, 'longitude' => '55.2744'],
            ])
            ->assertValidationPassed()
            ->formRequest()
            ->toDTO();

        $this->assertInstanceOf(TripRequestData::class, $data);
        $this->assertSame($city->id, $data->city_id);
        $this->assertInstanceOf(Point::class, $data->pickup);
        $this->assertSame(25.2048, $data->pickup->latitude);
        $this->assertSame(55.0, $data->pickup->longitude);
        $this->assertSame(25.1972, $data->dropoff->latitude);
        $this->assertSame(55.2744, $data->dropoff->longitude);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'city_id' => City::factory()->create()->id,
            'pickup' => ['latitude' => 25.2048, 'longitude' => 55.2708],
            'dropoff' => ['latitude' => 25.1972, 'longitude' => 55.2744],
            ...$overrides,
        ];
    }
}
