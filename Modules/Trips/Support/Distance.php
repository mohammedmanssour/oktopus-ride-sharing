<?php

namespace Modules\Trips\Support;

use Modules\Shared\Support\Point;

/**
 * The distance between two points.
 */
class Distance
{
    public const int EarthRadiusMetres = 6_371_000;

    /**
     * The straight-line distance: the great-circle distance by the haversine formula, on a sphere with
     * the mean Earth radius, in whole metres rounded half-up.
     */
    public static function straightLineMetres(Point $from, Point $to): int
    {
        $latitudeDelta = deg2rad($to->latitude - $from->latitude);
        $longitudeDelta = deg2rad($to->longitude - $from->longitude);

        $haversine = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($from->latitude)) * cos(deg2rad($to->latitude)) * sin($longitudeDelta / 2) ** 2;

        $centralAngle = 2 * asin(min(1.0, sqrt($haversine)));

        return (int) round(self::EarthRadiusMetres * $centralAngle, mode: PHP_ROUND_HALF_UP);
    }
}
