<?php

namespace Modules\Cities\Tests\Unit\Http\Requests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cities\Data\CityData;
use Modules\Cities\Data\TariffData;
use Modules\Cities\Http\Requests\StoreCityRequest;
use Modules\Cities\Models\City;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StoreCityRequestTest extends TestCase
{
    use RefreshDatabase,
        TestsFormRequests;

    #[Test]
    public function a_city_with_its_first_tariff_passes_validation(): void
    {
        $this->formRequest(StoreCityRequest::class)
            ->post($this->validPayload())
            ->assertValidationPassed()
            ->assertValidationData(['name', 'currency', 'base_fare', 'per_km_fare', 'per_minute_fare', 'minimum_fare', 'platform_fee']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[Test]
    #[DataProvider('edgeValuesProvider')]
    public function edge_values_pass_validation(array $overrides): void
    {
        $this->formRequest(StoreCityRequest::class)
            ->post([...$this->validPayload(), ...$overrides])
            ->assertValidationPassed();
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function edgeValuesProvider(): array
    {
        return [
            'zero fares' => [['base_fare' => 0, 'per_km_fare' => 0, 'per_minute_fare' => 0, 'minimum_fare' => 0]],
            'a zero platform fee' => [['platform_fee' => 0]],
            'a 100 percent platform fee' => [['platform_fee' => 100]],
            'a platform fee with two decimals' => [['platform_fee' => 12.25]],
            'a platform fee as a string' => [['platform_fee' => '12.5']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  list<string>  $errors
     */
    #[Test]
    #[DataProvider('invalidDataProvider')]
    public function invalid_data_fails_validation(array $overrides, array $errors): void
    {
        $this->formRequest(StoreCityRequest::class)
            ->post([...$this->validPayload(), ...$overrides])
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
            'a platform fee with three decimals' => [['platform_fee' => 12.345], ['platform_fee']],
            'a negative platform fee' => [['platform_fee' => -1], ['platform_fee']],
            'a platform fee with a plus sign' => [['platform_fee' => '+5'], ['platform_fee']],
            'a platform fee without a whole part' => [['platform_fee' => '.5'], ['platform_fee']],
            'a platform fee that is not a number' => [['platform_fee' => 'ten'], ['platform_fee']],
            'negative fares' => [
                ['base_fare' => -1, 'per_km_fare' => -1, 'per_minute_fare' => -1, 'minimum_fare' => -1],
                ['base_fare', 'per_km_fare', 'per_minute_fare', 'minimum_fare'],
            ],
            'fares in decimals' => [
                ['base_fare' => 2.5, 'per_km_fare' => 2.5, 'per_minute_fare' => 2.5, 'minimum_fare' => 2.5],
                ['base_fare', 'per_km_fare', 'per_minute_fare', 'minimum_fare'],
            ],
            'fares too large for the column' => [
                ['base_fare' => 2147483648, 'per_km_fare' => 2147483648, 'per_minute_fare' => 2147483648, 'minimum_fare' => 2147483648],
                ['base_fare', 'per_km_fare', 'per_minute_fare', 'minimum_fare'],
            ],
            'a currency outside the allowed list' => [['currency' => 'USD'], ['currency']],
        ];
    }

    #[Test]
    public function a_duplicate_name_fails_validation(): void
    {
        City::factory()->create(['name' => 'Dubai']);

        $this->formRequest(StoreCityRequest::class)
            ->post([...$this->validPayload(), 'name' => 'Dubai'])
            ->assertValidationFailed()
            ->assertValidationErrors(['name']);
    }

    #[Test]
    public function it_maps_the_payload_to_city_data(): void
    {
        $data = $this->formRequest(StoreCityRequest::class)
            ->post([...$this->validPayload(), 'platform_fee' => 12.5])
            ->assertValidationPassed()
            ->formRequest()
            ->toDTO();

        $this->assertInstanceOf(CityData::class, $data);
        $this->assertSame('Dubai', $data->name);
        $this->assertInstanceOf(TariffData::class, $data->tariff);
        $this->assertSame('AED', $data->tariff->currency);
        $this->assertSame('500', $data->tariff->base_fare->getAmount());
        $this->assertSame('AED', $data->tariff->base_fare->getCurrency()->getCode());
        $this->assertSame('200', $data->tariff->per_km_fare->getAmount());
        $this->assertSame('50', $data->tariff->per_minute_fare->getAmount());
        $this->assertSame('1500', $data->tariff->minimum_fare->getAmount());
        $this->assertSame(1250, $data->tariff->platform_fee->basisPoints);
    }

    #[Test]
    public function it_maps_the_fares_into_the_currency_when_the_body_sends_the_fares_first(): void
    {
        $data = $this->formRequest(StoreCityRequest::class)
            ->post([
                'base_fare' => 500,
                'per_km_fare' => 200,
                'per_minute_fare' => 50,
                'minimum_fare' => 1500,
                'platform_fee' => 15,
                'currency' => 'AED',
                'name' => 'Dubai',
            ])
            ->assertValidationPassed()
            ->formRequest()
            ->toDTO();

        $this->assertSame('AED', $data->tariff->base_fare->getCurrency()->getCode());
        $this->assertSame('AED', $data->tariff->minimum_fare->getCurrency()->getCode());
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
