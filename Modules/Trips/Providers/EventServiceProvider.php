<?php

namespace Modules\Trips\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Billing\Events\TripPaid;
use Modules\Trips\Events\NoDriverAcceptedTrip;
use Modules\Trips\Events\TripRequested;
use Modules\Trips\Listeners\CancelTripNoDriverAcceptedListener;
use Modules\Trips\Listeners\CheckTripWasAcceptedListener;
use Modules\Trips\Listeners\NotifyNearbyDriversOfTripListener;
use Modules\Trips\Listeners\SendTripReceiptListener;

class EventServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        TripRequested::class => [NotifyNearbyDriversOfTripListener::class, CheckTripWasAcceptedListener::class],
        NoDriverAcceptedTrip::class => [CancelTripNoDriverAcceptedListener::class],
        TripPaid::class => [SendTripReceiptListener::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;
}
