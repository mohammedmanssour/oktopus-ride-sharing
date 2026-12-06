<?php

namespace Modules\Drivers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Drivers\Actions\GoOffline;
use Modules\Drivers\Actions\GoOnline;
use Modules\Drivers\Data\DriverStatusData;
use Modules\Drivers\Transformers\DriverStatusTransformer;

/**
 * The driver's online status in the driver app: store goes online, destroy goes offline.
 * A repeated request changes nothing and answers the current status.
 */
class DriverOnlineStatusesController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        return $this->respondWith(GoOnline::make()->handle($request->user()));
    }

    public function destroy(Request $request): JsonResponse
    {
        return $this->respondWith(GoOffline::make()->handle($request->user()));
    }

    private function respondWith(DriverStatusData $status): JsonResponse
    {
        return fractal()
            ->item($status)
            ->transformWith(new DriverStatusTransformer)
            ->respond();
    }
}
