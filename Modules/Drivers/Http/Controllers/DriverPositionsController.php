<?php

namespace Modules\Drivers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Drivers\Actions\RecordDriverPosition;
use Modules\Drivers\Http\Requests\UpdateDriverPositionRequest;
use Modules\Drivers\Models\DriverPosition;
use Modules\Drivers\Transformers\DriverPositionTransformer;

/**
 * The driver's own position in the driver app: update sends it, show reads it with its stale mark.
 */
class DriverPositionsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respondWith($request->user()->currentDriverPosition);
    }

    public function update(UpdateDriverPositionRequest $request): JsonResponse
    {
        return $this->respondWith(RecordDriverPosition::make()->handle($request->user(), $request->toDTO()));
    }

    /**
     * A driver who never sent a position gets data: null. Fractal's null resource answers data: [], so it is not used.
     */
    private function respondWith(?DriverPosition $position): JsonResponse
    {
        if (! $position) {
            return response()->json(['data' => null]);
        }

        return fractal()
            ->item($position)
            ->transformWith(new DriverPositionTransformer)
            ->respond();
    }
}
