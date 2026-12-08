<?php

namespace Modules\Trips\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Trips\Actions\RequestTrip;
use Modules\Trips\Events\TripRequested;
use Modules\Trips\Http\Requests\StoreTripRequest;
use Modules\Trips\Models\Trip;

class TripsController extends Controller
{
    /**
     * A rider requests a trip and gets it with its estimate. Every user is a rider.
     * TripRequested tells the nearby drivers, on the queue, so the request does not wait for it.
     */
    public function store(StoreTripRequest $request): JsonResponse
    {
        $trip = RequestTrip::make()->handle($request->user(), $request->toDTO());
        event(new TripRequested($trip));

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->respond(201);
    }

    /**
     * The rider views their own trip at any status, with its driver and its payments. Another user's trip and a missing trip
     * give the same 404.
     */
    public function show(Request $request, int $tripId): JsonResponse
    {
        $trip = $request->user()->trips()->findOrFail($tripId);
        $trip->loadMissing('payments');

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->parseIncludes(['driver', 'payments'])
            ->respond();
    }
}
