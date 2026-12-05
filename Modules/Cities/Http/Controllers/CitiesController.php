<?php

namespace Modules\Cities\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Cities\Actions\CreateCity;
use Modules\Cities\Actions\UpdateCity;
use Modules\Cities\Events\CityCreated;
use Modules\Cities\Events\CityUpdated;
use Modules\Cities\Http\Requests\StoreCityRequest;
use Modules\Cities\Http\Requests\UpdateCityRequest;
use Modules\Cities\Models\City;

class CitiesController extends Controller
{
    /**
     * An admin or a rider lists the cities, by name, each with its current tariff.
     */
    public function index(): JsonResponse
    {
        $cities = City::query()
            ->with('currentTariff')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20);

        return fractal($cities, City::transformer())->respond();
    }

    /**
     * A rider views one city with its current tariff.
     */
    public function show(City $city): JsonResponse
    {
        return fractal()
            ->item($city->load('currentTariff'))
            ->transformWith(City::transformer())
            ->respond();
    }

    /**
     * An admin creates a city with its first tariff. Publishes CityCreated after the city commits.
     */
    public function store(StoreCityRequest $request): JsonResponse
    {
        $city = CreateCity::make()->handle($request->toDTO());
        event(new CityCreated($request->user(), $city, $city->toAuditableArray()));

        return fractal()
            ->item($city)
            ->transformWith(City::transformer())
            ->respond(201);
    }

    /**
     * An admin updates a city's name and tariff. New prices make a new tariff.
     * Publishes CityUpdated after the change commits; the audit log skips a no-op.
     */
    public function update(UpdateCityRequest $request, City $city): JsonResponse
    {
        $original = $city->toAuditableArray();
        $city = UpdateCity::make()->handle($city, $request->toDTO());
        event(new CityUpdated($request->user(), $city, $city->toAuditableArray(), $original));

        return fractal()
            ->item($city)
            ->transformWith(City::transformer())
            ->respond();
    }
}
