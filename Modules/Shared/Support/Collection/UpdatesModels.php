<?php

namespace Modules\Shared\Support\Collection;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

trait UpdatesModels
{
    public $updated = [];

    /**
     * Update the collection
     * 1. update models if they exist in the data.
     * 2. create data items if do not exist in collection.
     * 3. delete models that do not exist in the data.
     *
     * returnds the deleted items
     */
    public function update(array $data)
    {
        $collection = $this->keyBy('id');
        foreach ($data as $itemData) {
            if ($collection->has(data_get($itemData, 'id'))) {
                $model = $collection->get($itemData->id);
                $this->updateModel(
                    $model,
                    $itemData
                );
                $collection->updated[] = $model->id;

                continue;
            }

            $model = $this->createModel($itemData);
            $collection->put($model->id, $model);
        }

        $deleted = $collection->deleteAndRemoveUntouched();
        $this->items = $collection->all();

        return $deleted;
    }

    protected function updateModel(Model $model, $data): Model
    {
        $model
            ->fill(
                Arr::except($data->toArray(), ['id'])
            )
            ->save();

        return $model;
    }

    public function createModel($data): Model
    {
        throw new Exception('Not Implemented');
    }

    /**
     * delete all the models that was not changed or was not recently created, also remove the options that are not saved
     * This usaually called after an update
     * Returns the models that were deleted
     */
    public function deleteAndRemoveUntouched(): static
    {
        [$updated, $deleted] = $this->partition(function ($model) {
            if ($model->wasRecentlyCreated || in_array($model->id, $this->updated)) {
                return true;
            }

            if ($model->exists) {
                $model->delete();
            }

            return false;
        });

        $this->items = $updated->values()->all();

        return $deleted;
    }

    /** delete all items */
    public function delete()
    {
        $this->each(function (Model $option) {
            if (! $option->exists) {
                return;
            }
            $option->delete();
        });

        $this->items = [];

        return $this;
    }
}
