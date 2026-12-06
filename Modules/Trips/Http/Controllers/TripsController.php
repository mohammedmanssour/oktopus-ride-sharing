<?php

namespace Modules\Trips\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Trips\Actions\RequestTrip;
use Modules\Trips\Http\Requests\StoreTripRequest;
use Modules\Trips\Models\Trip;

class TripsController extends Controller
{
    /**
     * A rider requests a trip and gets it with its estimate. Every user is a rider.
     */
    public function store(StoreTripRequest $request): JsonResponse
    {
        $trip = RequestTrip::make()->handle($request->user(), $request->toDTO());

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->respond(201);
    }
}
