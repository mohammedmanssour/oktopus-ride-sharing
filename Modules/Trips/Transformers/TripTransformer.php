<?php

namespace Modules\Trips\Transformers;

use Illuminate\Support\Carbon;
use League\Fractal\Resource\Collection;
use League\Fractal\Resource\Item;
use League\Fractal\Resource\NullResource;
use League\Fractal\TransformerAbstract;
use Modules\Billing\Models\Payment;
use Modules\Cities\Models\City;
use Modules\Drivers\Transformers\DriverTransformer;
use Modules\Trips\Models\Trip;
use Modules\Users\Transformers\PublicUserTransformer;

/**
 * A trip, for its rider and for drivers alike. It holds the rider's identity only through the rider include,
 * and the controller chooses the includes: a client cannot ask for one.
 */
class TripTransformer extends TransformerAbstract
{
    /**
     * @var list<string>
     */
    protected array $defaultIncludes = ['city'];

    /**
     * @var list<string>
     */
    protected array $availableIncludes = ['driver', 'rider', 'payments'];

    /**
     * @return array{id: int, status: string, pickup: array{latitude: float, longitude: float}, dropoff: array{latitude: float, longitude: float}, distance_metres: int, predicted_seconds: ?int, estimate: array<string, mixed>, estimate_is_approximate: bool, matched_at: ?Carbon, departed_at: ?Carbon, picked_up_at: ?Carbon, completed_at: ?Carbon, final_fare: ?array<string, mixed>, is_fully_paid: bool, is_partially_paid: bool, cancelled_at: ?Carbon, cancellation_reason: ?array{code: string, message: string}, created_at: ?Carbon}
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
            'matched_at' => $model->matched_at,
            'departed_at' => $model->departed_at,
            'picked_up_at' => $model->picked_up_at,
            'completed_at' => $model->completed_at,
            'final_fare' => $model->final_fare?->transform(),
            'is_fully_paid' => $model->is_fully_paid,
            'is_partially_paid' => $model->is_partially_paid,
            'cancelled_at' => $model->cancelled_at,
            'cancellation_reason' => $model->cancellation_reason?->transform(),
            'created_at' => $model->created_at,
        ];
    }

    public function includeCity(Trip $model): Item
    {
        return $this->item($model->city, City::transformer());
    }

    /**
     * The driver who accepted the trip, with the vehicle plate; empty until the match.
     */
    public function includeDriver(Trip $model): Item|NullResource
    {
        if (! $model->driver) {
            return $this->null();
        }

        return $this->item($model->driver, new DriverTransformer);
    }

    /**
     * The rider, for the driver who accepted the trip; empty until the match, so a driver who views a requested
     * trip never learns who asked for it.
     */
    public function includeRider(Trip $model): Item|NullResource
    {
        if (! $model->driver_id) {
            return $this->null();
        }

        return $this->item($model->rider, new PublicUserTransformer);
    }

    /**
     * The payments of the trip, for its rider.
     */
    public function includePayments(Trip $model): Collection
    {
        return $this->collection($model->payments, Payment::transformer());
    }
}
