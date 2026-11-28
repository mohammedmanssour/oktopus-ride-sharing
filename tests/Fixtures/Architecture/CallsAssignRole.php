<?php

namespace Tests\Fixtures\Architecture;

use Modules\Users\Models\User;

/**
 * Breaks the "no assignRole()" rule on purpose, so the architecture test can prove it catches it.
 */
class CallsAssignRole
{
    public function grant(User $user): void
    {
        $user->assignRole('rider');
    }
}
