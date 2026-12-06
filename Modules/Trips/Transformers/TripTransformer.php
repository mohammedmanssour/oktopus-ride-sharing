<?php

namespace Modules\Trips\Transformers;

use Illuminate\Support\Carbon;
use League\Fractal\Resource\Item;
use League\Fractal\TransformerAbstract;
use Modules\Cities\Models\City;
use Modules\Trips\Models\Trip;

/**
 * A trip, for its rider and for drivers alike: it never holds the rider's identity.
 */
class TripTransformer extends TransformerAbstract
{
    /**
     * @var list<string>
     */
    protected array $defaultIncludes = ['city'];

    /**
     * @return array{id: int, status: string, pickup: array{latitude: float, longitude: float}, dropoff: array{latitude: float, longitude: float}, distance_metres: int, predicted_seconds: ?int, estimate: array<string, mixed>, estimate_is_approximate: bool, created_at: ?Carbon}
     */
    public function transform(Trip $model): array
    {
        return [
            'id' => $model->id,
            'status' => $model->status->value,
            'pickup' => [
                'latitude' => $model->pickup->latitude,
                'longitude' => $model->pickup->longitude,
            ],
            'dropoff' => [
                'latitude' => $model->dropoff->latitude,
                'longitude' => $model->dropoff->longitude,
            ],
            'distance_metres' => $model->distance_metres,
            'predicted_seconds' => $model->predicted_seconds,
            'estimate' => $model->estimate->transform(),
            'estimate_is_approximate' => $model->estimate_is_approximate,
            'created_at' => $model->created_at,
        ];
    }

    public function includeCity(Trip $model): Item
    {
        return $this->item($model->city, City::transformer());
    }
}
