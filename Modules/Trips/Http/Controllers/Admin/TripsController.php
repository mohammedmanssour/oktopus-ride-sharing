<?php

namespace Modules\Trips\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Trips\Models\Trip;

class TripsController extends Controller
{
    /**
     * An admin views a trip of any rider at any status, with its payments and the refunds of each payment.
     */
    public function show(Trip $trip): JsonResponse
    {
        return fractal()
            ->item($trip->load('payments.refunds'))
            ->transformWith(Trip::transformer())
            ->parseIncludes('payments.refunds')
            ->respond();
    }
}
