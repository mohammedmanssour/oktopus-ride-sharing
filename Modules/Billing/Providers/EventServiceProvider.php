<?php

namespace Modules\Billing\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Laravel\Cashier\Events\WebhookReceived;
use Modules\Billing\Events\TripPaymentFailed;
use Modules\Billing\Listeners\ChargeTripListener;
use Modules\Billing\Listeners\CreateBillingProfileForNewUser;
use Modules\Billing\Listeners\NotifyRiderOfFailedPaymentListener;
use Modules\Billing\Listeners\ReleaseAuthorizedPaymentListener;
use Modules\Billing\Listeners\SyncStripePaymentMethods;
use Modules\Trips\Events\TripCancelled;
use Modules\Trips\Events\TripCompleted;

class EventServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        Registered::class => [CreateBillingProfileForNewUser::class],
        WebhookReceived::class => [SyncStripePaymentMethods::class],
        TripCancelled::class => [ReleaseAuthorizedPaymentListener::class],
        TripCompleted::class => [ChargeTripListener::class],
        TripPaymentFailed::class => [NotifyRiderOfFailedPaymentListener::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;
}
