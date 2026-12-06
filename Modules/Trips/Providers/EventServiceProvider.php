<?php

namespace Modules\Trips\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Trips\Events\TripRequested;
use Modules\Trips\Listeners\NotifyNearbyDriversOfTrip;

class EventServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        TripRequested::class => [NotifyNearbyDriversOfTrip::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;
}
