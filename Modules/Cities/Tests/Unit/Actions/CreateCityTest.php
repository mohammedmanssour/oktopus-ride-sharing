<?php

namespace Modules\Cities\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cities\Actions\CreateCity;
use Modules\Cities\Data\CityData;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class CreateCityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_the_city_pointing_to_its_first_tariff(): void
    {
        $city = CreateCity::make()->handle($this->dubai());

        $this->assertSame(1, City::query()->count());
        $this->assertSame(1, Tariff::query()->count());

        $city = City::query()->with('currentTariff')->findOrFail($city->id);
        $tariff = $city->currentTariff;
        $this->assertSame('Dubai', $city->name);
        $this->assertSame($city->id, $tariff->city_id);
        $this->assertSame('AED', $tariff->currency);
        $this->assertSame('500', $tariff->base_fare->getAmount());
        $this->assertSame('AED', $tariff->base_fare->getCurrency()->getCode());
        $this->assertSame('200', $tariff->per_km_fare->getAmount());
        $this->assertSame('50', $tariff->per_minute_fare->getAmount());
        $this->assertSame('1500', $tariff->minimum_fare->getAmount());
        $this->assertSame(1250, $tariff->platform_fee->basisPoints);
    }

    #[Test]
    public function it_returns_the_city_with_its_current_tariff_loaded(): void
    {
        $city = CreateCity::make()->handle($this->dubai());

        $this->assertTrue($city->relationLoaded('currentTariff'));
        $this->assertSame($city->current_tariff_id, $city->currentTariff->id);
    }

    #[Test]
    public function nothing_is_kept_when_the_tariff_insert_fails(): void
    {
        Tariff::creating(fn () => throw new RuntimeException('tariff insert failed'));

        try {
            CreateCity::make()->handle($this->dubai());
            $this->fail('The tariff insert did not fail.');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, City::query()->count());
        $this->assertSame(0, Tariff::query()->count());
    }

    private function dubai(): CityData
    {
        return CityData::fromArray([
            'name' => 'Dubai',
            'tariff' => [
                'currency' => 'AED',
                'base_fare' => 500,
                'per_km_fare' => 200,
                'per_minute_fare' => 50,
                'minimum_fare' => 1500,
                'platform_fee' => 12.5,
            ],
        ]);
    }
}
