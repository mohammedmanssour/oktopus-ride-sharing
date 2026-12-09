<?php

namespace Modules\Trips\Http\Controllers\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Trips\Actions\CompleteTrip;
use Modules\Trips\Events\TripCompleted;
use Modules\Trips\Models\Trip;

class TripCompletionsController extends Controller
{
    /**
     * The trip's driver completes the trip: a trip in progress becomes completed, with its final fare.
     * TripCompleted follows only a completion that happened.
     * Another user gets the same 404 as a missing trip; a trip at another status gives 409.
     */
    public function store(Request $request, int $tripId): JsonResponse
    {
        $trip = CompleteTrip::make()->handle($request->user(), Trip::query()->findOrFail($tripId));
        event(new TripCompleted($trip));

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->parseIncludes('rider')
            ->respond();
    }
}
