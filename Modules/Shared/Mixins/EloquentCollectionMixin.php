<?php

namespace Modules\Shared\Mixins;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class EloquentCollectionMixin
{
    public function setRelation()
    {
        /**
         * sets relation to all models in collection
         */
        return function (string $relation, mixed $value): Collection {
            /** @var Collection $this */
            $this->each(fn ($model) => $model->setRelation($relation, $value));

            return $this;
        };
    }

    public function remove()
    {
        /**
         * removes item from collection
         */
        return function (Model|int $item): Collection {
            /** @var Collection $this */
            $this->items = $this->reject(fn ($model) => $item instanceof Model ? $model->is($item) : $model->getKey() == $item)
                ->all();

            return $this;
        };
    }

    public function destroy()
    {
        /**
         * remove model from collection and delete model
         */
        return function (Model $item): Collection {
            $item->delete();
            /** @var Collection $this */
            $this->remove($item);

            return $this;
        };
    }
}
