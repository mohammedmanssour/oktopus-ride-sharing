<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Events\UserLoggedIn;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminLoginControllerTest extends TestCase
{
    use RefreshDatabase;

    private const array FROM_FRONTEND = ['Referer' => 'http://localhost'];

    private const string GENERIC_FAILURE = 'The provided credentials do not match our records.';

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost']]);
    }

    #[Test]
    public function an_admin_logs_in_with_a_token_bound_to_the_admin_panel_only(): void
    {
        $admin = $this->userWithRole(Role::Admin);

        $token = $this->postJson(route('admin.login.attempt'), $this->credentials($admin))
            ->assertOk()
            ->assertJsonPath('data.id', $admin->id)
            ->json('meta.token');

        $this->assertSame(['admin-panel'], $admin->tokens()->sole()->abilities);

        $this->startNextRequest();

        $this->withToken($token)
            ->putJson(route('admin.users.roles.admin.grant', $this->userWithRole(Role::Rider)))
            ->assertOk();
    }

    #[Test]
    public function an_admin_logs_in_with_a_session_bound_to_the_admin_panel(): void
    {
        $admin = $this->userWithRole(Role::Admin);

        $this->postJson(route('admin.login.attempt'), $this->credentials($admin), self::FROM_FRONTEND)
            ->assertOk()
            ->assertJsonPath('meta.token', null);

        $this->assertAuthenticatedAs($admin);
        $this->assertSame(Channel::AdminPanel->value, session('channel'));
    }

    #[Test]
    #[DataProvider('loginModes')]
    public function a_rider_with_the_right_password_is_refused_like_a_wrong_password(array $headers): void
    {
        $rider = $this->userWithRole(Role::Rider);

        $this->postJson(route('admin.login.attempt'), $this->credentials($rider), $headers)
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', self::GENERIC_FAILURE)
            ->assertJsonPath('meta.token', null);

        $this->assertGuest();
        $this->assertNull(session('channel'));
        $this->assertSame(0, $rider->tokens()->count());
        $this->assertSame(1, RateLimiter::attempts($this->throttleKey($rider)));
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function loginModes(): array
    {
        return [
            'token' => [[]],
            'session' => [self::FROM_FRONTEND],
        ];
    }

    #[Test]
    public function failed_attempts_on_both_logins_share_one_throttle(): void
    {
        $admin = $this->userWithRole(Role::Admin);
        $wrongPassword = ['email' => $admin->email, 'password' => 'wrong-password'];

        foreach (range(1, 3) as $attempt) {
            $this->postJson(route('login.attempt'), $wrongPassword)->assertUnprocessable();
        }
        foreach (range(1, 2) as $attempt) {
            $this->postJson(route('admin.login.attempt'), $wrongPassword)->assertUnprocessable();
        }

        $this->postJson(route('admin.login.attempt'), $this->credentials($admin))->assertTooManyRequests();
        $this->postJson(route('login.attempt'), $this->credentials($admin))->assertTooManyRequests();
    }

    #[Test]
    public function the_login_event_carries_the_admin_panel_channel(): void
    {
        Event::fake([UserLoggedIn::class]);
        $admin = $this->userWithRole(Role::Admin);

        $this->postJson(route('admin.login.attempt'), $this->credentials($admin))->assertOk();

        Event::assertDispatched(
            UserLoggedIn::class,
            fn (UserLoggedIn $event) => $event->user->is($admin) && $event->channel === Channel::AdminPanel,
        );
    }

    /**
     * The test app keeps the login's session and resolved guards for the next request,
     * so the token would never be read. A token client sends neither; drop both.
     */
    private function startNextRequest(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function userWithRole(Role $role): User
    {
        return GrantRole::make()->handle(User::factory()->create(), $role);
    }

    private function throttleKey(User $user): string
    {
        return strtolower($user->email).'|127.0.0.1';
    }

    /**
     * @return array{email: string, password: string}
     */
    private function credentials(User $user): array
    {
        return ['email' => $user->email, 'password' => 'password'];
    }
}
