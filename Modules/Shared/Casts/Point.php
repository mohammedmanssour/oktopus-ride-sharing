<?php

namespace Modules\Shared\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Support\Point as SupportPoint;

/**
 * Casts two columns to a Point: the attribute `pickup` reads `pickup_latitude` and `pickup_longitude`.
 *
 * @implements CastsAttributes<?SupportPoint, ?SupportPoint>
 */
class Point implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?SupportPoint
    {
        $latitude = $attributes["{$key}_latitude"] ?? null;
        $longitude = $attributes["{$key}_longitude"] ?? null;

        if (is_null($latitude) || is_null($longitude)) {
            return null;
        }

        return SupportPoint::fromArray(['latitude' => (float) $latitude, 'longitude' => (float) $longitude]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, ?float>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if (is_null($value)) {
            return ["{$key}_latitude" => null, "{$key}_longitude" => null];
        }

        return ["{$key}_latitude" => $value->latitude, "{$key}_longitude" => $value->longitude];
    }
}
