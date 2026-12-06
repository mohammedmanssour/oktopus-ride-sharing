<?php

namespace Modules\Trips\Http\Controllers\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Trips\Actions\DepartTrip;
use Modules\Trips\Models\Trip;

class TripDeparturesController extends Controller
{
    /**
     * The trip's driver leaves for the pickup point: a matched trip becomes en route.
     * Another user gets the same 404 as a missing trip; a trip at another status gives 409.
     */
    public function store(Request $request, int $tripId): JsonResponse
    {
        $trip = DepartTrip::make()->handle($request->user(), Trip::query()->findOrFail($tripId));

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->parseIncludes('driver')
            ->respond();
    }
}
