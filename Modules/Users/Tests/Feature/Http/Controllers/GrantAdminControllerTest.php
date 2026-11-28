<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GrantAdminControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_admin_on_the_admin_panel_grants_admin_to_a_rider(): void
    {
        $rider = $this->userWithRole(Role::Rider);

        $response = $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $rider))
            ->assertOk()
            ->assertJsonPath('data.id', $rider->id);

        $this->assertEqualsCanonicalizing(['rider', 'admin'], $response->json('data.roles'));
    }

    #[Test]
    public function granting_admin_to_an_existing_admin_answers_the_same_and_keeps_one_admin_role(): void
    {
        $existingAdmin = $this->userWithRole(Role::Rider);
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        $this->withToken($token)->putJson(route('admin.users.roles.admin.grant', $existingAdmin))->assertOk();

        $response = $this->withToken($token)
            ->putJson(route('admin.users.roles.admin.grant', $existingAdmin))
            ->assertOk();

        $this->assertEqualsCanonicalizing(['rider', 'admin'], $response->json('data.roles'));
    }

    #[Test]
    public function an_unknown_user_is_not_found(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', 999999))
            ->assertNotFound();
    }

    #[Test]
    public function a_rider_on_the_admin_panel_is_forbidden(): void
    {
        $target = $this->userWithRole(Role::Rider);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Rider), Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $target))
            ->assertForbidden();

        $this->assertFalse($target->hasRole(Role::Admin));
    }

    #[Test]
    public function an_admin_with_a_user_app_token_is_forbidden(): void
    {
        $target = $this->userWithRole(Role::Rider);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::UserApp))
            ->putJson(route('admin.users.roles.admin.grant', $target))
            ->assertForbidden();

        $this->assertFalse($target->hasRole(Role::Admin));
    }

    #[Test]
    public function a_request_without_a_credential_is_unauthenticated(): void
    {
        $this->putJson(route('admin.users.roles.admin.grant', $this->userWithRole(Role::Rider)))
            ->assertUnauthorized();
    }

    #[Test]
    public function the_newly_granted_admin_passes_the_admin_check_on_their_next_request(): void
    {
        $rider = $this->userWithRole(Role::Rider);
        $riderToken = $this->tokenFor($rider, Channel::AdminPanel);
        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $rider))
            ->assertOk();
        $this->startNextRequest();

        $this->withToken($riderToken)
            ->putJson(route('admin.users.roles.admin.grant', $this->userWithRole(Role::Rider)))
            ->assertOk();
    }

    /**
     * The test app keeps the user the Sanctum guard resolved on the previous request,
     * so a second request would run as that user. Drop the guards, as a real request does.
     */
    private function startNextRequest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    private function userWithRole(Role $role): User
    {
        return GrantRole::make()->handle(User::factory()->create(), $role);
    }

    private function tokenFor(User $user, Channel $channel): string
    {
        return $user->createToken('app', [$channel->value])->plainTextToken;
    }
}
