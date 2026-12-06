<?php

namespace Modules\Drivers\Transformers;

use Carbon\CarbonInterface;
use League\Fractal\TransformerAbstract;
use Modules\Drivers\Models\DriverPosition;

/**
 * A driver's position and whether it is stale, computed at read time.
 */
class DriverPositionTransformer extends TransformerAbstract
{
    /**
     * @return array{latitude: float, longitude: float, created_at: CarbonInterface, is_stale: bool}
     */
    public function transform(DriverPosition $position): array
    {
        return [
            'latitude' => $position->latitude,
            'longitude' => $position->longitude,
            'created_at' => $position->created_at,
            'is_stale' => $position->isStale(),
        ];
    }
}
