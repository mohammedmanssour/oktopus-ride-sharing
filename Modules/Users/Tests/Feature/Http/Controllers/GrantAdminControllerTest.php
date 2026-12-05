<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Audit\Models\AuditEntry;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\StartsNextRequest;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GrantAdminControllerTest extends TestCase
{
    use RefreshDatabase,
        StartsNextRequest;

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
    public function a_grant_leaves_one_audit_entry_with_the_admin_the_user_and_the_roles_before_and_after(): void
    {
        $this->freezeSecond();
        $admin = $this->userWithRole(Role::Admin);
        $rider = $this->userWithRole(Role::Rider);

        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $rider))
            ->assertOk();

        $entry = AuditEntry::query()->sole();
        $this->assertSame($admin->id, $entry->admin_id);
        $this->assertSame('user.admin_granted', $entry->action);
        $this->assertSame($rider->getMorphClass(), $entry->record_type);
        $this->assertSame($rider->id, $entry->record_id);
        $this->assertSame(['roles' => ['rider']], $entry->original);
        $this->assertSame(['roles' => ['admin', 'rider']], $entry->changes);
        $this->assertTrue($entry->created_at->equalTo(now()));
    }

    #[Test]
    public function the_audit_values_hold_only_the_roles(): void
    {
        $rider = $this->userWithRole(Role::Rider);
        $rider->createToken('app', [Channel::UserApp->value]);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $rider))
            ->assertOk();

        $entry = AuditEntry::query()->sole();
        $this->assertSame(['roles'], array_keys($entry->original));
        $this->assertSame(['roles'], array_keys($entry->changes));
        $this->assertStringNotContainsString($rider->password, json_encode([$entry->original, $entry->changes], JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function granting_admin_to_an_existing_admin_leaves_no_audit_entry(): void
    {
        $existingAdmin = $this->userWithRole(Role::Admin);

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $existingAdmin))
            ->assertOk();

        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function a_grant_to_a_user_who_became_an_admin_after_the_request_loaded_them_leaves_no_audit_entry(): void
    {
        $rider = $this->userWithRole(Role::Rider);
        Route::bind('user', function (string $id): User {
            $user = User::query()->with('roles')->findOrFail($id);
            GrantRole::make()->handle(User::query()->findOrFail($id), Role::Admin);

            return $user;
        });

        $this->withToken($this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $rider))
            ->assertOk();

        $this->assertTrue($rider->hasRole(Role::Admin));
        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function a_failed_audit_write_keeps_the_grant_answers_ok_and_reports_the_error(): void
    {
        Exceptions::fake();
        $rider = $this->userWithRole(Role::Rider);
        $token = $this->tokenFor($this->userWithRole(Role::Admin), Channel::AdminPanel);
        Schema::drop('audit_entries');

        $this->withToken($token)
            ->putJson(route('admin.users.roles.admin.grant', $rider))
            ->assertOk();

        $this->assertTrue($rider->hasRole(Role::Admin));
        Exceptions::assertReported(QueryException::class);
    }

    #[Test]
    public function an_audit_entry_stays_after_its_admin_is_deleted_and_loses_only_the_admin(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $rider = $this->userWithRole(Role::Rider);
        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $rider))
            ->assertOk();

        $admin->delete();

        $entry = AuditEntry::query()->sole();
        $this->assertNull($entry->admin_id);
        $this->assertSame($rider->id, $entry->record_id);
    }

    #[Test]
    public function an_audit_entry_stays_after_its_user_is_deleted_and_keeps_the_record_id(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $rider = $this->userWithRole(Role::Rider);
        $this->withToken($this->tokenFor($admin, Channel::AdminPanel))
            ->putJson(route('admin.users.roles.admin.grant', $rider))
            ->assertOk();

        $rider->delete();

        $entry = AuditEntry::query()->sole();
        $this->assertSame($rider->id, $entry->record_id);
        $this->assertSame($admin->id, $entry->admin_id);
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

    private function userWithRole(Role $role): User
    {
        return GrantRole::make()->handle(User::factory()->create(), $role);
    }

    private function tokenFor(User $user, Channel $channel): string
    {
        return $user->createToken('app', [$channel->value])->plainTextToken;
    }
}
