<?php

namespace Modules\Drivers\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Drivers\Events\DriverApplicationApproved;
use Modules\Drivers\Events\DriverApplicationRejected;
use Modules\Drivers\Listeners\NotifyApplicantOfDecision;

class EventServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        DriverApplicationApproved::class => [NotifyApplicantOfDecision::class],
        DriverApplicationRejected::class => [NotifyApplicantOfDecision::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;
}
