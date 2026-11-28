<?php

namespace Modules\Cities\Tests\Unit\Http\Requests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cities\Data\CityData;
use Modules\Cities\Data\TariffData;
use Modules\Cities\Http\Requests\UpdateCityRequest;
use Modules\Cities\Models\City;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UpdateCityRequestTest extends TestCase
{
    use RefreshDatabase,
        TestsFormRequests;

    private City $city;

    protected function setUp(): void
    {
        parent::setUp();

        $this->city = City::factory()->create(['name' => 'Dubai']);
    }

    #[Test]
    public function the_city_keeping_its_own_name_passes_validation(): void
    {
        $this->formRequest(UpdateCityRequest::class)
            ->addRouteParameter('city', $this->city->id)
            ->put($this->validPayload())
            ->assertValidationPassed()
            ->assertValidationData(['name', 'currency', 'base_fare', 'per_km_fare', 'per_minute_fare', 'minimum_fare', 'platform_fee']);
    }

    #[Test]
    public function the_name_of_another_city_fails_validation(): void
    {
        City::factory()->create(['name' => 'Sharjah']);

        $this->formRequest(UpdateCityRequest::class)
            ->addRouteParameter('city', $this->city->id)
            ->put([...$this->validPayload(), 'name' => 'Sharjah'])
            ->assertValidationFailed()
            ->assertValidationErrors(['name']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  list<string>  $errors
     */
    #[Test]
    #[DataProvider('invalidDataProvider')]
    public function invalid_data_fails_validation(array $overrides, array $errors): void
    {
        $this->formRequest(UpdateCityRequest::class)
            ->addRouteParameter('city', $this->city->id)
            ->put([...$this->validPayload(), ...$overrides])
            ->assertValidationFailed()
            ->assertValidationErrors($errors);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidDataProvider(): array
    {
        return [
            'every field missing' => [
                ['name' => null, 'currency' => null, 'base_fare' => null, 'per_km_fare' => null, 'per_minute_fare' => null, 'minimum_fare' => null, 'platform_fee' => null],
                ['name', 'currency', 'base_fare', 'per_km_fare', 'per_minute_fare', 'minimum_fare', 'platform_fee'],
            ],
            'a platform fee above 100 percent' => [['platform_fee' => 120], ['platform_fee']],
            'a negative fare' => [['base_fare' => -1], ['base_fare']],
            'a currency outside the allowed list' => [['currency' => 'USD'], ['currency']],
        ];
    }

    #[Test]
    public function it_maps_the_payload_to_city_data(): void
    {
        $data = $this->formRequest(UpdateCityRequest::class)
            ->addRouteParameter('city', $this->city->id)
            ->put([...$this->validPayload(), 'name' => 'Dubai City', 'platform_fee' => 12.5])
            ->assertValidationPassed()
            ->formRequest()
            ->toDTO();

        $this->assertInstanceOf(CityData::class, $data);
        $this->assertSame('Dubai City', $data->name);
        $this->assertInstanceOf(TariffData::class, $data->tariff);
        $this->assertSame('AED', $data->tariff->currency);
        $this->assertSame('500', $data->tariff->base_fare->getAmount());
        $this->assertSame('AED', $data->tariff->base_fare->getCurrency()->getCode());
        $this->assertSame('200', $data->tariff->per_km_fare->getAmount());
        $this->assertSame('50', $data->tariff->per_minute_fare->getAmount());
        $this->assertSame('1500', $data->tariff->minimum_fare->getAmount());
        $this->assertSame(1250, $data->tariff->platform_fee->basisPoints);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'name' => 'Dubai',
            'currency' => 'AED',
            'base_fare' => 500,
            'per_km_fare' => 200,
            'per_minute_fare' => 50,
            'minimum_fare' => 1500,
            'platform_fee' => 15,
        ];
    }
}
