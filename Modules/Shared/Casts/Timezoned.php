<?php

namespace Modules\Shared\Casts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

class Timezoned implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonInterface
    {
        if (! $value) {
            return null;
        }

        return Date::parse($value)->setTimezone($model->getTimezone());
    }

    public function set(Model $model, string $key, mixed $value, array $attributes)
    {
        if (! $value) {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->useAppTimezone()->toDateTimeString();
        }

        return Date::parse($value, $model->getTimezone())->useAppTimezone()->toDateTimeString();
    }
}
