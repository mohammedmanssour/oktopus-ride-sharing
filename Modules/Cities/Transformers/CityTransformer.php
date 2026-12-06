<?php

namespace Modules\Cities\Transformers;

use Illuminate\Support\Carbon;
use League\Fractal\Resource\Item;
use League\Fractal\Resource\NullResource;
use League\Fractal\TransformerAbstract;
use Modules\Cities\Models\City;

class CityTransformer extends TransformerAbstract
{
    /**
     * @var list<string>
     */
    protected array $availableIncludes = ['current_tariff'];

    /**
     * @return array{id: int, name: string, created_at: ?Carbon}
     */
    public function transform(City $model): array
    {
        return [
            'id' => $model->id,
            'name' => $model->name,
            'created_at' => $model->created_at,
        ];
    }

    public function includeCurrentTariff(City $model): Item|NullResource
    {
        if (! $model->currentTariff) {
            return $this->null();
        }

        return $this->item($model->currentTariff, new TariffTransformer);
    }
}
