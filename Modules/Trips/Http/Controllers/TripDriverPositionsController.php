<?php

namespace Modules\Trips\Http\Controllers;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Drivers\Models\DriverPosition;
use Modules\Drivers\Transformers\DriverPositionTransformer;
use Modules\Trips\Enums\TripStatus;

class TripDriverPositionsController extends Controller
{
    /**
     * The rider views the newest position of their driver, with the stale mark, while the trip is matched,
     * en route or in progress. Another user's trip, a trip at another status and a missing trip give the same
     * 404; a driver who never sent a position gives 404 too.
     */
    public function show(Request $request, int $tripId): JsonResponse
    {
        $trip = $request->user()->trips()
            ->status(TripStatus::matchedAndOpen())
            ->findOrFail($tripId);

        $position = $trip->driver->currentDriverPosition
            ?? throw (new ModelNotFoundException)->setModel(DriverPosition::class);

        return fractal()
            ->item($position)
            ->transformWith(new DriverPositionTransformer)
            ->respond();
    }
}
