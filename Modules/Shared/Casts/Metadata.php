<?php

namespace Modules\Shared\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Shared\Support\Metadata as MetadataValueObject;

class Metadata implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes)
    {
        if (! $value) {
            return new MetadataValueObject;
        }

        $data = Json::decode($attributes[$key]);

        return new MetadataValueObject(Arr::wrap($data));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes)
    {
        if (! $value) {
            return [$key => null];
        }

        return [$key => Json::encode($value)];
    }

    public function serialize($model, string $key, $value, array $attributes)
    {
        return $value->toArray();
    }
}
