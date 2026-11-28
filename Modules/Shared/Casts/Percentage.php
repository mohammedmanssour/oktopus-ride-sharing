<?php

namespace Modules\Shared\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Support\Percentage as SupportPercentage;

/**
 * Casts a basis-points column (12.5% = 1250) to a Percentage.
 */
class Percentage implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?SupportPercentage
    {
        if (is_null($value)) {
            return null;
        }

        return SupportPercentage::fromBasisPoints((int) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if (is_null($value)) {
            return null;
        }

        if ($value instanceof SupportPercentage) {
            return $value->basisPoints;
        }

        return SupportPercentage::fromPercent($value)->basisPoints;
    }
}
