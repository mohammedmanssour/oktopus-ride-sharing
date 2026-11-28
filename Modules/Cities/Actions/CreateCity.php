<?php

namespace Modules\Cities\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Cities\Data\CityData;
use Modules\Cities\Models\City;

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
            $tariff = $city->tariffs()->create($data->tariff->toArray());

            $city->currentTariff()->associate($tariff)->save();

            return $city;
        });
    }
}
