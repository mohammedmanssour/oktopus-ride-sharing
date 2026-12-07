<?php

namespace Modules\Trips\Http\Controllers\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Trips\Models\Trip;

class TripsController extends Controller
{
    /**
     * Any active driver views a trip while it is requested, without the rider's identity. The driver of a trip
     * views it at any status, with the rider. Another driver's trip and a missing trip give the same 404.
     */
    public function show(Request $request, int $tripId): JsonResponse
    {
        $driver = $request->user();
        $trip = Trip::query()
            ->visibleToDriver($driver)
            ->findOrFail($tripId);

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->parseIncludesWhen($trip->isDriver($driver), ['rider'])
            ->respond();
    }
}
