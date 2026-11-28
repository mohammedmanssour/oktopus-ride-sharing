<?php

namespace Modules\Cities\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Cities\Actions\CreateCity;
use Modules\Cities\Http\Requests\StoreCityRequest;
use Modules\Cities\Models\City;

class CitiesController extends Controller
{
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
}
