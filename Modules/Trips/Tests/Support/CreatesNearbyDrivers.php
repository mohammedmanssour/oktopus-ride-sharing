<?php

namespace Modules\Trips\Tests\Support;

use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Models\DriverPosition;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Shared\Support\Distance;
use Modules\Shared\Support\Point;
use Modules\Users\Models\User;

/**
 * Builds drivers around a pickup point, for tests of the nearby-driver query and what uses it.
 */
trait CreatesNearbyDrivers
{
    /**
     * An active driver, online, whose newest position is the given distance straight north of the point
     * and the given number of seconds old.
     */
    protected function driverNorthOf(Point $point, int $metres, int $positionAgeSeconds = 0): User
    {
        return $this->activeOnlineDriverAt($this->pointNorthOf($point, $metres), $positionAgeSeconds);
    }

    /**
     * An active driver (licence valid today), online, with one position at the given point.
     *
     * @param  array{latitude: float, longitude: float}  $position
     */
    protected function activeOnlineDriverAt(array $position, int $positionAgeSeconds = 0): User
    {
        $driver = User::factory()->create();
        DriverApplication::factory()->for($driver)->approved()->create();
        DriverStatusChange::factory()->for($driver)->online()->create();
        DriverPosition::factory()->for($driver, 'user')->create([...$position, 'created_at' => now()->subSeconds($positionAgeSeconds)]);

        return $driver->load('currentDriverStatus', 'driverProfile');
    }

    /**
     * On one meridian the great-circle distance is the Earth radius times the latitude difference in radians,
     * so a point straight north is exactly the given distance away.
     *
     * @return array{latitude: float, longitude: float}
     */
    protected function pointNorthOf(Point $point, int $metres): array
    {
        return [
            'latitude' => round($point->latitude + rad2deg($metres / Distance::EarthRadiusMetres), 7),
            'longitude' => $point->longitude,
        ];
    }
}
