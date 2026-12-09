<?php

namespace Modules\Trips\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use League\Fractal\Pagination\IlluminatePaginatorAdapter;
use Modules\Trips\Actions\RequestTrip;
use Modules\Trips\Events\TripRequested;
use Modules\Trips\Http\Requests\IndexTripsRequest;
use Modules\Trips\Http\Requests\StoreTripRequest;
use Modules\Trips\Models\Trip;

class TripsController extends Controller
{
    /**
     * The rider lists their own trips, newest first, 20 for each page, each with its payments. With `status`,
     * only the trips at that status.
     */
    public function index(IndexTripsRequest $request): JsonResponse
    {
        $trips = $request->user()->trips()
            ->with(['city', 'payments'])
            ->when($request->validated('status'), fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate(20);

        return fractal()
            ->collection($trips)
            ->transformWith(Trip::transformer())
            ->parseIncludes('payments')
            ->paginateWith(new IlluminatePaginatorAdapter($trips))
            ->respond();
    }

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
