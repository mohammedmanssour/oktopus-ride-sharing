<?php

namespace Modules\Trips\Http\Controllers\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Trips\Actions\MatchTrip;
use Modules\Trips\Models\Trip;

class TripMatchesController extends Controller
{
    /**
     * An online driver accepts a requested trip and gets it, matched, without the rider's identity.
     * A trip at any other status and a missing trip give the same 404, as the view does.
     */
    public function store(Request $request, int $tripId): JsonResponse
    {
        $trip = MatchTrip::make()->handle($request->user(), Trip::query()->findOrFail($tripId));

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->parseIncludes('driver')
            ->respond(201);
    }
}
