<?php

namespace Modules\Users\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GrantRoleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function granting_the_same_role_twice_leaves_one_role(): void
    {
        $user = User::factory()->create();
        [$firstRequest, $secondRequest] = $this->loadInTwoRequests($user);

        GrantRole::make()->handle($firstRequest, Role::Rider);
        GrantRole::make()->handle($secondRequest, Role::Rider);

        $this->assertSame(['rider'], $user->getRoleNames()->all());
    }

    #[Test]
    public function granting_two_different_roles_keeps_both(): void
    {
        $user = User::factory()->create();
        [$firstRequest, $secondRequest] = $this->loadInTwoRequests($user);

        GrantRole::make()->handle($firstRequest, Role::Admin);
        GrantRole::make()->handle($secondRequest, Role::Driver);

        $this->assertEqualsCanonicalizing(['rider', 'admin', 'driver'], $user->getRoleNames()->all());
    }

    #[Test]
    public function the_granted_role_is_added_to_already_loaded_roles_without_a_new_query(): void
    {
        $user = User::factory()->create();
        GrantRole::make()->handle($user, Role::Rider);
        $user->load('roles');

        GrantRole::make()->handle($user, Role::Driver);
        GrantRole::make()->handle($user, Role::Driver);

        DB::enableQueryLog();
        $this->assertEqualsCanonicalizing(['rider', 'driver'], $user->getRoleNames()->all());
        $this->assertSame([], DB::getQueryLog());
    }

    /**
     * Two copies of one user, each with its roles already loaded, as two parallel requests would hold them.
     *
     * @return array{User, User}
     */
    private function loadInTwoRequests(User $user): array
    {
        return [
            User::query()->with('roles')->findOrFail($user->id),
            User::query()->with('roles')->findOrFail($user->id),
        ];
    }
}
