<?php

namespace Modules\Billing\Listeners;

use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Billing\Actions\CreateBillingProfile;
use Modules\Users\Models\User;

/**
 * Makes a new user's billing profile and payment provider customer, so the customer exists before the rider
 * adds a first card, and two parallel first setups cannot create two customers.
 *
 * It is queued: a slow or failed provider never fails the registration. The job retries on a provider
 * failure; when every try fails, the rider's first setup makes the customer instead.
 */
class CreateBillingProfileForNewUser implements ShouldQueue
{
    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    public function handle(Registered $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        CreateBillingProfile::make()->handle($event->user);
    }
}
