<?php

namespace Modules\Users\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Users\Actions\AttemptAdminLogin;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Data\LoginData;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AttemptAdminLoginTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_token_login_issues_a_token_bound_to_the_admin_panel_only(): void
    {
        $admin = $this->userWithRole(Role::Admin);

        $token = AttemptAdminLogin::make()->handle($this->loginData($admin, fromFrontend: false));

        $this->assertSame(['admin-panel'], $token->accessToken->abilities);
        $this->assertModelIs($admin, Auth::user());
    }

    #[Test]
    public function a_session_login_binds_the_session_to_the_admin_panel(): void
    {
        $admin = $this->userWithRole(Role::Admin);

        $token = AttemptAdminLogin::make()->handle($this->loginData($admin, fromFrontend: true));

        $this->assertNull($token);
        $this->assertSame('admin-panel', session('channel'));
        $this->assertModelIs($admin, Auth::user());
    }

    #[Test]
    public function a_rider_with_the_right_password_is_refused_and_not_logged_in(): void
    {
        $rider = $this->userWithRole(Role::Rider);

        try {
            AttemptAdminLogin::make()->handle($this->loginData($rider, fromFrontend: true));
            $this->fail('A rider was let in to the admin panel.');
        } catch (ValidationException $exception) {
            $this->assertSame(['The provided credentials do not match our records.'], $exception->errors()['email']);
        }

        $this->assertFalse(Auth::check());
        $this->assertNull(session('channel'));
    }

    private function userWithRole(Role $role): User
    {
        return GrantRole::make()->handle(User::factory()->create(), $role);
    }

    private function loginData(User $user, bool $fromFrontend): LoginData
    {
        return LoginData::fromArray([
            'fromFrontend' => $fromFrontend,
            'ip' => fake()->ipv4(),
            'email' => $user->email,
            'password' => 'password',
        ]);
    }
}
