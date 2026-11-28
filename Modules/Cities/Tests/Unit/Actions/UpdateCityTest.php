<?php

namespace Modules\Cities\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Modules\Cities\Actions\CreateCity;
use Modules\Cities\Actions\UpdateCity;
use Modules\Cities\Data\CityData;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class UpdateCityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_changed_fare_makes_a_new_tariff_and_leaves_the_old_one_as_it_was(): void
    {
        $city = $this->dubai();
        $oldTariff = $city->currentTariff;
        $oldRow = $oldTariff->getRawOriginal();

        $returned = UpdateCity::make()->handle($city, $this->dubaiData(['per_km_fare' => 250]));

        $this->assertSame(2, Tariff::query()->count());
        $city->refresh();
        $this->assertNotSame($oldTariff->id, $city->current_tariff_id);
        $this->assertSame('250', $city->currentTariff->per_km_fare->getAmount());
        $this->assertSame('500', $city->currentTariff->base_fare->getAmount());
        $this->assertSame($city->id, $city->currentTariff->city_id);
        $this->assertEquals($oldRow, $oldTariff->fresh()->getRawOriginal());
        $this->assertSame($city->current_tariff_id, $returned->currentTariff->id);
    }

    #[Test]
    public function a_changed_platform_fee_makes_a_new_tariff(): void
    {
        $city = $this->dubai();

        UpdateCity::make()->handle($city, $this->dubaiData(['platform_fee' => 15]));

        $this->assertSame(2, Tariff::query()->count());
        $this->assertSame(1500, $city->refresh()->currentTariff->platform_fee->basisPoints);
    }

    #[Test]
    public function a_changed_name_alone_makes_no_new_tariff(): void
    {
        $city = $this->dubai();
        $tariffId = $city->current_tariff_id;

        UpdateCity::make()->handle($city, $this->dubaiData(['name' => 'Dubai City']));

        $city->refresh();
        $this->assertSame('Dubai City', $city->name);
        $this->assertSame($tariffId, $city->current_tariff_id);
        $this->assertSame(1, Tariff::query()->count());
    }

    #[Test]
    public function a_changed_currency_makes_a_new_tariff_in_that_currency(): void
    {
        $city = $this->dubai();

        UpdateCity::make()->handle($city, $this->dubaiData(['currency' => 'USD']));

        $this->assertSame(2, Tariff::query()->count());
        $tariff = $city->refresh()->currentTariff;
        $this->assertSame('USD', $tariff->currency);
        $this->assertSame('USD', $tariff->base_fare->getCurrency()->getCode());
        $this->assertSame('500', $tariff->base_fare->getAmount());
    }

    #[Test]
    public function the_same_values_write_nothing(): void
    {
        $city = $this->dubai();
        $updatedAt = $city->updated_at;
        $this->travel(1)->hours();

        UpdateCity::make()->handle($city, $this->dubaiData());

        $this->assertSame(1, Tariff::query()->count());
        $this->assertEquals($updatedAt, $city->refresh()->updated_at);
    }

    #[Test]
    public function the_last_write_wins(): void
    {
        $city = $this->dubai();
        $firstAdminsCopy = City::query()->findOrFail($city->id);
        $secondAdminsCopy = City::query()->findOrFail($city->id);

        UpdateCity::make()->handle($firstAdminsCopy, $this->dubaiData(['name' => 'Dubai One', 'base_fare' => 600]));
        UpdateCity::make()->handle($secondAdminsCopy, $this->dubaiData(['name' => 'Dubai Two', 'base_fare' => 700]));

        $city->refresh();
        $this->assertSame('Dubai Two', $city->name);
        $this->assertSame('700', $city->currentTariff->base_fare->getAmount());
        $this->assertSame(3, Tariff::query()->count());
    }

    #[Test]
    public function nothing_is_kept_when_the_tariff_insert_fails(): void
    {
        $city = $this->dubai();
        $tariffId = $city->current_tariff_id;
        Tariff::creating(fn () => throw new RuntimeException('tariff insert failed'));

        try {
            UpdateCity::make()->handle($city, $this->dubaiData(['name' => 'Dubai City', 'base_fare' => 900]));
            $this->fail('The tariff insert did not fail.');
        } catch (RuntimeException) {
        }

        $city = City::query()->findOrFail($city->id);
        $this->assertSame('Dubai', $city->name);
        $this->assertSame($tariffId, $city->current_tariff_id);
        $this->assertSame(1, Tariff::query()->count());
    }

    private function dubai(): City
    {
        return CreateCity::make()->handle($this->dubaiData())->refresh();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function dubaiData(array $overrides = []): CityData
    {
        $values = [
            'name' => 'Dubai',
            'currency' => 'AED',
            'base_fare' => 500,
            'per_km_fare' => 200,
            'per_minute_fare' => 50,
            'minimum_fare' => 1500,
            'platform_fee' => 12.5,
            ...$overrides,
        ];

        return CityData::fromArray(['name' => $values['name'], 'tariff' => Arr::except($values, 'name')]);
    }
}
