<?php

namespace Modules\Cities\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Cities\Data\CityData;
use Modules\Cities\Models\City;

/**
 * Updates a city's name and prices. New prices make a new tariff and move the
 * city's pointer to it in one transaction; the old tariff stays as it was
 * (docs/adr/0003-immutable-tariffs.md). Unchanged values write nothing, and
 * the last write wins.
 */
class UpdateCity
{
    use AsFake,
        AsObject;

    public function handle(City $city, CityData $data): City
    {
        return DB::transaction(function () use ($city, $data): City {
            $city->name = $data->name;

            if (! $city->currentTariff?->equals($data->tariff)) {
                $city->currentTariff()->associate($city->tariffs()->create($data->tariff->toArray()));
            }

            $city->save();

            return $city;
        });
    }
}
