<?php

namespace Modules\Drivers\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Drivers\Exceptions\DriverLicenceExpiredException;
use Modules\Drivers\Exceptions\NoDriverProfileException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a driver through only with a driver profile whose licence is valid today (app time zone),
 * the same rule as ApproveDriverApplication. Use after the driver-app group, as `active-driver`.
 * It refuses and changes nothing: a refused online driver stays online.
 */
class EnsureActiveDriver
{
    public function handle(Request $request, Closure $next): Response
    {
        $profile = $request->user()->driverProfile;

        if (! $profile) {
            throw new NoDriverProfileException;
        }

        if ($profile->licence_expires_at->lt(today())) {
            throw new DriverLicenceExpiredException;
        }

        return $next($request);
    }
}
