<?php

namespace Modules\Trips\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Trips\Actions\CancelTripByRider;
use Modules\Trips\Events\TripCancelled;
use Modules\Trips\Models\Trip;

class TripCancellationsController extends Controller
{
    /**
     * The rider cancels their trip before pickup and gets it, cancelled, with its driver.
     * Another user gets the same 404 as a missing trip; a trip in progress or ended gives 409.
     * TripCancelled follows only a cancel that happened.
     */
    public function store(Request $request, int $tripId): JsonResponse
    {
        $trip = CancelTripByRider::make()->handle($request->user(), Trip::query()->findOrFail($tripId));
        event(new TripCancelled($trip));

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->parseIncludes('driver')
            ->respond();
    }
}
