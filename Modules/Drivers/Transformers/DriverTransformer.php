<?php

namespace Modules\Drivers\Transformers;

use Modules\Users\Models\User;
use Modules\Users\Transformers\PublicUserTransformer;

/**
 * The driver of a trip as the rider sees them: the public user and the vehicle plate of the driver profile,
 * read at the time of the answer.
 */
class DriverTransformer extends PublicUserTransformer
{
    /**
     * @return array{id: int, name: string, profile_picture: ?string, vehicle_plate: ?string}
     */
    public function transform(User $model): array
    {
        return [
            ...parent::transform($model),
            'vehicle_plate' => $model->driverProfile?->vehicle_plate,
        ];
    }
}
