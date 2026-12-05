<?php

namespace Modules\Users\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Users\Actions\AttemptLoginWithRole;
use Modules\Users\Data\LoginData;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AttemptLoginWithRoleTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;

    private const string IP = '10.0.0.1';

    /**
     * @return array<string, array{Role, Channel}>
     */
    public static function channels(): array
    {
        return [
            'user app' => [Role::Rider, Channel::UserApp],
            'admin panel' => [Role::Admin, Channel::AdminPanel],
            'driver app' => [Role::Driver, Channel::DriverApp],
        ];
    }

    #[Test]
    #[DataProvider('channels')]
    public function a_token_login_issues_a_token_bound_to_the_channel_only(Role $role, Channel $channel): void
    {
        $user = $this->userWithRole($role);

        $token = AttemptLoginWithRole::make()->handle($this->loginData($user, $role, fromFrontend: false), $channel);

        $this->assertSame([$channel->value], $token->accessToken->abilities);
        $this->assertModelIs($user, Auth::user());
    }

    #[Test]
    #[DataProvider('channels')]
    public function a_session_login_binds_the_session_to_the_channel(Role $role, Channel $channel): void
    {
        $user = $this->userWithRole($role);

        $token = AttemptLoginWithRole::make()->handle($this->loginData($user, $role, fromFrontend: true), $channel);

        $this->assertNull($token);
        $this->assertSame($channel->value, session('channel'));
        $this->assertModelIs($user, Auth::user());
    }

    #[Test]
    public function an_unverified_rider_logs_in_to_the_user_app(): void
    {
        $rider = User::factory()->unverified()->create();

        AttemptLoginWithRole::make()->handle($this->loginData($rider, Role::Rider, fromFrontend: false), Channel::UserApp);

        $this->assertModelIs($rider, Auth::user());
    }

    #[Test]
    #[DataProvider('channels')]
    public function a_user_without_the_role_is_refused_like_a_wrong_password_and_not_logged_in(Role $role, Channel $channel): void
    {
        $user = User::factory()->create();
        $user->syncRoles([]);

        try {
            AttemptLoginWithRole::make()->handle($this->loginData($user, $role, fromFrontend: true), $channel);
            $this->fail('A user without the role was let in.');
        } catch (ValidationException $exception) {
            $this->assertSame(['The provided credentials do not match our records.'], $exception->errors()['email']);
        }

        $this->assertFalse(Auth::check());
        $this->assertNull(session('channel'));
        $this->assertSame(1, RateLimiter::attempts(strtolower($user->email).'|'.self::IP));
    }

    #[Test]
    public function a_wrong_password_is_refused(): void
    {
        $rider = User::factory()->create();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided credentials do not match our records.');

        AttemptLoginWithRole::make()->handle(
            $this->loginData($rider, Role::Rider, fromFrontend: false, password: 'wrong-password'),
            Channel::UserApp,
        );
    }

    #[Test]
    public function a_locked_out_user_is_refused_with_too_many_requests_even_with_the_right_password(): void
    {
        $rider = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            RateLimiter::hit(strtolower($rider->email).'|'.self::IP);
        }

        try {
            AttemptLoginWithRole::make()->handle($this->loginData($rider, Role::Rider, fromFrontend: false), Channel::UserApp);
            $this->fail('A locked-out user was let in.');
        } catch (ValidationException $exception) {
            $this->assertSame(429, $exception->status);
        }

        $this->assertFalse(Auth::check());
    }

    private function loginData(User $user, Role $role, bool $fromFrontend, string $password = 'password'): LoginData
    {
        return LoginData::fromArray([
            'fromFrontend' => $fromFrontend,
            'ip' => self::IP,
            'email' => $user->email,
            'password' => $password,
            'role' => $role,
        ]);
    }
}
