<?php

namespace Modules\Cities\Transformers;

use Illuminate\Support\Carbon;
use League\Fractal\TransformerAbstract;
use Modules\Cities\Models\Tariff;

class TariffTransformer extends TransformerAbstract
{
    /**
     * @return array{id: int, currency: string, base_fare: array<string, mixed>, per_km_fare: array<string, mixed>, per_minute_fare: array<string, mixed>, minimum_fare: array<string, mixed>, platform_fee: float, created_at: ?Carbon}
     */
    public function transform(Tariff $model): array
    {
        return [
            'id' => $model->id,
            'currency' => $model->currency,
            'base_fare' => $model->base_fare->transform(),
            'per_km_fare' => $model->per_km_fare->transform(),
            'per_minute_fare' => $model->per_minute_fare->transform(),
            'minimum_fare' => $model->minimum_fare->transform(),
            'platform_fee' => $model->platform_fee->toPercent(),
            'created_at' => $model->created_at,
        ];
    }
}
