<?php

namespace Modules\Drivers\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Models\User;

/**
 * An admin rejects a pending driver application with a reason. The applicant gets no role and may apply again.
 *
 * Run it inside AuditAdminAction with the application locked, so the status save and the audit entry
 * commit together, and a parallel decision is seen by the pending check.
 */
class RejectDriverApplication
{
    use AsFake,
        AsObject;

    public function handle(DriverApplication $application, User $admin, string $reason): DriverApplication
    {
        $application->ensureDecidableBy($admin);

        $application->reject($reason);

        return $application;
    }
}
