<?php

namespace Modules\Drivers\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Enums\DriverApplicationStatus;
use Modules\Drivers\Exceptions\ApplicationNotPendingException;
use Modules\Drivers\Exceptions\LicenceExpiredException;
use Modules\Drivers\Exceptions\OwnApplicationException;
use Modules\Drivers\Models\DriverApplication;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;

/**
 * An admin approves a pending driver application: the status becomes approved and the applicant gets the driver role.
 * The approved application is the driver profile (docs/adr/0006-driver-profile-is-the-approved-application.md).
 *
 * Run it inside AuditAdminAction with the application locked, so the status save, the role grant and
 * the audit entry commit together, and a parallel decision is seen by the pending check.
 */
class ApproveDriverApplication
{
    use AsFake,
        AsObject;

    public function handle(DriverApplication $application, User $admin): DriverApplication
    {
        $this->ensureApplicationMayBeApproved($application, $admin);

        $application->status = DriverApplicationStatus::Approved;
        $application->save();

        GrantRole::make()->handle($application->user, Role::Driver);

        return $application;
    }

    /**
     * Only a pending application, of another user, with a licence valid today (app time zone) can be approved.
     */
    private function ensureApplicationMayBeApproved(DriverApplication $application, User $admin): void
    {
        if ($application->status !== DriverApplicationStatus::Pending) {
            throw new ApplicationNotPendingException;
        }

        if ($application->user_id === $admin->id) {
            throw new OwnApplicationException;
        }

        if ($application->licence_expires_at->lt(today())) {
            throw new LicenceExpiredException;
        }
    }
}
