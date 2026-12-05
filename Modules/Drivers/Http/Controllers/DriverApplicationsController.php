<?php

namespace Modules\Drivers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Drivers\Actions\ApplyAsADriver;
use Modules\Drivers\Http\Requests\StoreDriverApplicationRequest;
use Modules\Drivers\Models\DriverApplication;

class DriverApplicationsController extends Controller
{
    /**
     * A signed-in user applies to become a driver, whatever roles they hold.
     */
    public function store(StoreDriverApplicationRequest $request): JsonResponse
    {
        $application = ApplyAsADriver::make()->handle($request->user(), $request->toDTO());

        return fractal()
            ->item($application)
            ->transformWith(DriverApplication::transformer())
            ->respond(201);
    }

    /**
     * The signed-in user's latest application. 404 when they never applied.
     * Two applications made at the same moment are told apart by id.
     */
    public function show(Request $request): JsonResponse
    {
        $application = $request->user()
            ->driverApplications()
            ->latest()
            ->latest('id')
            ->firstOrFail();

        return fractal()
            ->item($application)
            ->transformWith(DriverApplication::transformer())
            ->respond();
    }
}
