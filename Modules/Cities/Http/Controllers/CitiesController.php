<?php

namespace Modules\Cities\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Cities\Actions\CreateCity;
use Modules\Cities\Actions\UpdateCity;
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
     * An admin creates a city with its first tariff.
     */
    public function store(StoreCityRequest $request): JsonResponse
    {
        return fractal()
            ->item(CreateCity::make()->handle($request->toDTO()))
            ->transformWith(City::transformer())
            ->respond(201);
    }

    /**
     * An admin updates a city's name and tariff. New prices make a new tariff.
     */
    public function update(UpdateCityRequest $request, City $city): JsonResponse
    {
        return fractal()
            ->item(UpdateCity::make()->handle($city, $request->toDTO()))
            ->transformWith(City::transformer())
            ->respond();
    }
}
