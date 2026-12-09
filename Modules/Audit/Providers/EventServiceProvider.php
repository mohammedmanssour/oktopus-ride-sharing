<?php

namespace Modules\Audit\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Audit\Listeners\RecordAdminAction;
use Modules\Billing\Events\RefundCreated;
use Modules\Cities\Events\CityCreated;
use Modules\Cities\Events\CityUpdated;
use Modules\Drivers\Events\DriverApplicationApproved;
use Modules\Drivers\Events\DriverApplicationRejected;
use Modules\Users\Events\AdminGranted;

class EventServiceProvider extends ServiceProvider
{
    /**
     * Each admin action event extends Modules\Shared\Events\AdminAction and goes to the one listener.
     * The dispatcher matches interfaces but not parent classes, so each event is listed here.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        AdminGranted::class => [RecordAdminAction::class],
        CityCreated::class => [RecordAdminAction::class],
        CityUpdated::class => [RecordAdminAction::class],
        DriverApplicationApproved::class => [RecordAdminAction::class],
        DriverApplicationRejected::class => [RecordAdminAction::class],
        RefundCreated::class => [RecordAdminAction::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;
}
