<?php

namespace Modules\Drivers\Transformers;

use Carbon\CarbonInterface;
use League\Fractal\TransformerAbstract;
use Modules\Drivers\Data\DriverStatusData;

/**
 * A driver status and since when it holds. since is null for a driver who never went online.
 */
class DriverStatusTransformer extends TransformerAbstract
{
    /**
     * @return array{status: string, since: ?CarbonInterface}
     */
    public function transform(DriverStatusData $data): array
    {
        return [
            'status' => $data->status->value,
            'since' => $data->since,
        ];
    }
}
