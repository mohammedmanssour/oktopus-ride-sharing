<?php

namespace Modules\Users\Tests\Support;

use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;

/**
 * Builds a user who holds a role, and a token bound to one channel, for tests that call the API
 * as a real client does: with a bearer token, not Sanctum::actingAs().
 */
trait CreatesUsersWithRoles
{
    protected function userWithRole(Role $role): User
    {
        return GrantRole::make()->handle(User::factory()->create(), $role);
    }

    protected function tokenFor(User $user, Channel $channel): string
    {
        return $user->createToken('app', [$channel->value])->plainTextToken;
    }
}
