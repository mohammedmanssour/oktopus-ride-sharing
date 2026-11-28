<?php

namespace Modules\Cities\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Cities\Data\CityData;
use Modules\Cities\Models\City;
use Modules\Shared\Support\Money;
use Money\Currency;

/**
 * Creates a city with its first tariff. The city, the tariff and the city's
 * pointer to it are one transaction, so no reader sees a city without a tariff.
 */
class CreateCity
{
    use AsFake,
        AsObject;

    public function handle(CityData $data): City
    {
        return DB::transaction(function () use ($data): City {
            $city = City::query()->create(['name' => $data->name]);
            $currency = new Currency($data->currency);

            $tariff = $city->tariffs()->create([
                'currency' => $data->currency,
                'base_fare' => Money::fromInt($data->base_fare, $currency),
                'per_km_fare' => Money::fromInt($data->per_km_fare, $currency),
                'per_minute_fare' => Money::fromInt($data->per_minute_fare, $currency),
                'minimum_fare' => Money::fromInt($data->minimum_fare, $currency),
                'platform_fee' => $data->platform_fee,
            ]);

            $city->currentTariff()->associate($tariff)->save();

            return $city;
        });
    }
}
