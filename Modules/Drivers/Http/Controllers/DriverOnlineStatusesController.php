<?php

namespace Modules\Drivers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Actions\GoOnline;
use Modules\Drivers\Data\DriverStatusData;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Transformers\DriverStatusTransformer;

/**
 * The driver's online status in the driver app: store goes online, destroy goes offline.
 * A repeated request changes nothing and answers the current status. A busy driver is refused both.
 */
class DriverOnlineStatusesController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        return $this->respondWith(GoOnline::make()->handle($request->user()));
    }

    public function destroy(Request $request): JsonResponse
    {
        return $this->respondWith(ChangeDriverStatus::make()->handle($request->user(), DriverStatus::Offline));
    }

    private function respondWith(DriverStatusData $status): JsonResponse
    {
        return fractal()
            ->item($status)
            ->transformWith(new DriverStatusTransformer)
            ->respond();
    }
}
