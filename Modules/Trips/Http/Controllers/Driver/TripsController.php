<?php

namespace Modules\Trips\Http\Controllers\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Models\Trip;

class TripsController extends Controller
{
    /**
     * Any active driver views a trip while it is requested, without the rider's identity.
     * A trip at any other status and a missing trip give the same 404.
     */
    public function show(int $tripId): JsonResponse
    {
        $trip = Trip::query()
            ->status(TripStatus::Requested)
            ->findOrFail($tripId);

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->respond();
    }
}
