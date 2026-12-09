<?php

namespace Modules\Trips\Http\Controllers\Driver;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use League\Fractal\Pagination\IlluminatePaginatorAdapter;
use Modules\Trips\Http\Requests\IndexTripsRequest;
use Modules\Trips\Models\Trip;

class TripsController extends Controller
{
    /**
     * The driver lists the trips they accepted, newest first, 20 for each page, each with its rider. With
     * `status`, only the trips at that status.
     */
    public function index(IndexTripsRequest $request): JsonResponse
    {
        $trips = $request->user()->drivenTrips()
            ->with(['city', 'rider', 'payments'])
            ->when($request->validated('status'), fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate(20);

        return fractal()
            ->collection($trips)
            ->transformWith(Trip::transformer())
            ->parseIncludes('rider')
            ->paginateWith(new IlluminatePaginatorAdapter($trips))
            ->respond();
    }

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
