<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Events\UserLoggedIn;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\CreatesUsersWithRoles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DriverLoginControllerTest extends TestCase
{
    use CreatesUsersWithRoles,
        RefreshDatabase;

    private const array FROM_FRONTEND = ['Referer' => 'http://localhost'];

    private const string GENERIC_FAILURE = 'The provided credentials do not match our records.';

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost']]);
    }

    #[Test]
    public function a_driver_logs_in_with_a_token_bound_to_the_driver_app_only(): void
    {
        $driver = $this->userWithRole(Role::Driver);

        $response = $this->postJson(route('driver.login.attempt'), $this->credentials($driver))
            ->assertOk()
            ->assertJsonPath('data.id', $driver->id)
            ->assertJsonMissingPath('data.driver_profile');

        $this->assertContains(Role::Driver->value, $response->json('data.roles'));
        $this->assertIsString($response->json('meta.token'));
        $this->assertSame(['driver-app'], $driver->tokens()->sole()->abilities);
    }

    #[Test]
    public function a_driver_logs_in_with_a_session_bound_to_the_driver_app(): void
    {
        $driver = $this->userWithRole(Role::Driver);

        $this->postJson(route('driver.login.attempt'), $this->credentials($driver), self::FROM_FRONTEND)
            ->assertOk()
            ->assertJsonPath('meta.token', null);

        $this->assertAuthenticatedAs($driver);
        $this->assertSame(Channel::DriverApp->value, session('channel'));
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[Test]
    #[DataProvider('loginModes')]
    public function a_rider_with_the_right_password_is_refused_like_a_wrong_password(array $headers): void
    {
        $rider = $this->userWithRole(Role::Rider);

        $this->postJson(route('driver.login.attempt'), $this->credentials($rider), $headers)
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
    public function a_rider_who_sends_a_role_in_the_body_is_still_refused(): void
    {
        $rider = $this->userWithRole(Role::Rider);

        $this->postJson(route('driver.login.attempt'), [...$this->credentials($rider), 'role' => Role::Driver->value])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', self::GENERIC_FAILURE);

        $this->assertGuest();
    }

    #[Test]
    public function failed_attempts_on_the_user_and_driver_logins_share_one_throttle(): void
    {
        $driver = $this->userWithRole(Role::Driver);
        $wrongPassword = ['email' => $driver->email, 'password' => 'wrong-password'];

        foreach (range(1, 3) as $attempt) {
            $this->postJson(route('login.attempt'), $wrongPassword)->assertUnprocessable();
        }
        foreach (range(1, 2) as $attempt) {
            $this->postJson(route('driver.login.attempt'), $wrongPassword)->assertUnprocessable();
        }

        $this->postJson(route('driver.login.attempt'), $this->credentials($driver))->assertTooManyRequests();
    }

    #[Test]
    public function the_login_event_carries_the_driver_app_channel(): void
    {
        Event::fake([UserLoggedIn::class]);
        $driver = $this->userWithRole(Role::Driver);

        $this->postJson(route('driver.login.attempt'), $this->credentials($driver))->assertOk();

        Event::assertDispatched(
            UserLoggedIn::class,
            fn (UserLoggedIn $event) => $event->user->is($driver) && $event->channel === Channel::DriverApp,
        );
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
