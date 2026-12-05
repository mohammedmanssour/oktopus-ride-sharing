<?php

namespace Modules\Drivers\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Models\DriverApplication;
use Modules\Drivers\Notifications\DriverApplicationDecidedNotification;

/**
 * Emails the applicant the decision on their driver application: approved, or rejected with the reason.
 */
class SendApplicationDecision
{
    use AsFake,
        AsObject;

    public function handle(DriverApplication $application): void
    {
        $application->user->notify(new DriverApplicationDecidedNotification($application));
    }
}
