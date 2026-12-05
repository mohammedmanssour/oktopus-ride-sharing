<?php

namespace Modules\Users\Events;

use Modules\Shared\Events\AdminAction;
use Modules\Users\Models\User;

/**
 * An admin granted the admin role to a user through the admin panel. The operator's command does not publish it.
 */
class AdminGranted extends AdminAction
{
    /**
     * @param  User  $admin  the admin who granted the role
     * @param  User  $user  the user who was granted the role
     * @param  array<string, mixed>  $changes  the user's audit values after the grant, see User::toAuditableArray()
     * @param  array<string, mixed>  $original  the user's audit values before the grant
     */
    public function __construct(User $admin, User $user, array $changes, array $original)
    {
        parent::__construct($admin, $user, $changes, $original);
    }

    public function action(): string
    {
        return 'user.admin_granted';
    }
}
