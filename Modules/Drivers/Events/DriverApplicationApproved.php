<?php

namespace Modules\Drivers\Events;

use Modules\Drivers\Models\DriverApplication;
use Modules\Shared\Events\AdminAction;
use Modules\Users\Models\User;

/**
 * An admin approved a driver application through the admin panel; the applicant became a driver.
 */
class DriverApplicationApproved extends AdminAction
{
    /**
     * @param  User  $admin  the admin who approved the application
     * @param  DriverApplication  $application  the approved application
     * @param  array<string, mixed>  $changes  the application's audit values after the approval, see DriverApplication::toAuditableArray()
     * @param  array<string, mixed>  $original  the application's audit values before the approval
     */
    public function __construct(User $admin, private readonly DriverApplication $application, array $changes, array $original)
    {
        parent::__construct($admin, $application, $changes, $original);
    }

    /**
     * The approved application: the record this event carries, typed.
     */
    public function application(): DriverApplication
    {
        return $this->application;
    }

    public function action(): string
    {
        return 'driver_application.approved';
    }
}
