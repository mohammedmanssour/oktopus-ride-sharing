<?php

namespace Modules\Users\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Modules\Users\Actions\AttemptLogin;
use Modules\Users\Data\LoginData;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AttemptLoginTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[DataProvider('sourceDataProvider')]
    public function user_can_login(bool $fromFrontend)
    {
        $user = User::factory()->unverified()->create(['email' => fake()->safeEmail()]);

        $data = LoginData::fromArray([
            'fromFrontend' => $fromFrontend,
            'ip' => fake()->ipv4(),
            'email' => $user->email,
            'password' => 'password',
        ]);

        $token = AttemptLogin::make()->handle($data);

        if ($fromFrontend) {
            $this->assertNull($token);
        } else {
            $this->assertInstanceOf(NewAccessToken::class, $token);
        }
        $this->assertTrue(Auth::check());
        $this->assertModelIs($user, Auth::user());
    }

    public static function sourceDataProvider()
    {
        return [
            'from frontend' => ['fromFrontend' => true],
            'from client' => ['fromFrontend' => false],
        ];
    }

    #[Test]
    public function user_can_not_login_because_of_too_many_requests()
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(trans('auth.throttle', [
            'seconds' => 60,
        ]));

        RateLimiter::shouldReceive('tooManyAttempts')->andReturn(true);
        RateLimiter::shouldReceive('availableIn')->andReturn(60);

        $data = LoginData::fromArray([
            'ip' => fake()->ipv4(),
            'email' => fake()->email(),
            'password' => fake()->password(),
        ]);

        AttemptLogin::make()->handle($data);
    }

    #[Test]
    public function user_can_not_login_because_of_invalid_credentials()
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided credentials do not match our records.');

        RateLimiter::shouldReceive('tooManyAttempts')->andReturn(false);
        RateLimiter::shouldReceive('hit')->andReturn(1);
        $data = LoginData::fromArray([
            'ip' => fake()->ipv4(),
            'email' => fake()->email(),
            'password' => fake()->password(),
        ]);

        AttemptLogin::make()->handle($data);
    }
}
