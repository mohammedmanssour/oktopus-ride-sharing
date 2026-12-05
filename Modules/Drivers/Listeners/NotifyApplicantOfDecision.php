<?php

namespace Modules\Drivers\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Modules\Drivers\Actions\SendApplicationDecision;
use Modules\Drivers\Events\DriverApplicationApproved;
use Modules\Drivers\Events\DriverApplicationRejected;
use Modules\Drivers\Models\DriverApplication;

/**
 * Emails the applicant when an admin approves or rejects their application.
 *
 * The decision's event is dispatched inside the decision's transaction (ADR 0005), so this listener
 * is queued only after the commit: a decision that rolls back sends no email. The dispatcher honours
 * ShouldHandleEventsAfterCommit only for a sync listener; a queued one needs ShouldQueueAfterCommit
 * (which extends ShouldQueue), so it implements both. The job retries only when the send throws,
 * so the applicant gets the email once.
 */
class NotifyApplicantOfDecision implements ShouldHandleEventsAfterCommit, ShouldQueueAfterCommit
{
    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    public function handle(DriverApplicationApproved|DriverApplicationRejected $event): void
    {
        /** @var DriverApplication $application */
        $application = $event->record;

        SendApplicationDecision::make()->handle($application);
    }
}
