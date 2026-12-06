<?php

namespace Modules\Cities\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Audit\Support\AuditAdminAction;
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

        return fractal($cities, City::transformer())
            ->parseIncludes('current_tariff')
            ->respond();
    }

    /**
     * A rider views one city with its current tariff.
     */
    public function show(City $city): JsonResponse
    {
        return fractal()
            ->item($city->load('currentTariff'))
            ->transformWith(City::transformer())
            ->parseIncludes('current_tariff')
            ->respond();
    }

    /**
     * An admin creates a city with its first tariff. Publishes CityCreated inside the create's transaction.
     */
    public function store(StoreCityRequest $request): JsonResponse
    {
        $city = AuditAdminAction::make()
            ->setChangesUsing(fn (City $result): array => $result->toAuditableArray())
            ->makeEventUsing(fn (City $result, array $changes): CityCreated => new CityCreated($request->user(), $result, $changes))
            ->watch(fn (): City => CreateCity::make()->handle($request->toDTO()));

        return fractal()
            ->item($city)
            ->transformWith(City::transformer())
            ->parseIncludes('current_tariff')
            ->respond(201);
    }

    /**
     * An admin updates a city's name and tariff. New prices make a new tariff.
     * Publishes CityUpdated inside the change's transaction; the audit log skips a no-op.
     */
    public function update(UpdateCityRequest $request, City $city): JsonResponse
    {
        $city = AuditAdminAction::make()
            ->lock($city)
            ->setOriginalUsing(fn (): array => $city->toAuditableArray())
            ->setChangesUsing(fn (City $result): array => $result->toAuditableArray())
            ->makeEventUsing(fn (City $result, array $changes, array $original): CityUpdated => new CityUpdated($request->user(), $result, $changes, $original))
            ->watch(fn (): City => UpdateCity::make()->handle($city, $request->toDTO()));

        return fractal()
            ->item($city)
            ->transformWith(City::transformer())
            ->parseIncludes('current_tariff')
            ->respond();
    }
}
