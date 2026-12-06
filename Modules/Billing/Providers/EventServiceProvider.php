<?php

namespace Modules\Billing\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Laravel\Cashier\Events\WebhookReceived;
use Modules\Billing\Listeners\CreateBillingProfileForNewUser;
use Modules\Billing\Listeners\SyncStripePaymentMethods;

class EventServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        Registered::class => [CreateBillingProfileForNewUser::class],
        WebhookReceived::class => [SyncStripePaymentMethods::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;
}
