<?php

namespace Modules\Trips\Http\Controllers\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Trips\Actions\CompleteTrip;
use Modules\Trips\Models\Trip;

class TripCompletionsController extends Controller
{
    /**
     * The trip's driver completes the trip: a trip in progress becomes completed, with its final fare.
     * Another user gets the same 404 as a missing trip; a trip at another status gives 409.
     */
    public function store(Request $request, int $tripId): JsonResponse
    {
        $trip = CompleteTrip::make()->handle($request->user(), Trip::query()->findOrFail($tripId));

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->parseIncludes('driver')
            ->respond();
    }
}
