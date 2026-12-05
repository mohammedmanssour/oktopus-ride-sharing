<?php

namespace Modules\Drivers\Events;

use Modules\Drivers\Models\DriverApplication;
use Modules\Shared\Events\AdminAction;
use Modules\Users\Models\User;

/**
 * An admin rejected a driver application with a reason through the admin panel.
 */
class DriverApplicationRejected extends AdminAction
{
    /**
     * @param  User  $admin  the admin who rejected the application
     * @param  DriverApplication  $application  the rejected application
     * @param  array<string, mixed>  $changes  the application's audit values after the rejection, see DriverApplication::toAuditableArray()
     * @param  array<string, mixed>  $original  the application's audit values before the rejection
     */
    public function __construct(User $admin, DriverApplication $application, array $changes, array $original)
    {
        parent::__construct($admin, $application, $changes, $original);
    }

    public function action(): string
    {
        return 'driver_application.rejected';
    }
}
