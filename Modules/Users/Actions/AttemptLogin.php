<?php

namespace Modules\Users\Actions;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Concerns\AuthenticatesUser;
use Modules\Users\Data\LoginData;
use Modules\Users\Enums\Channel;

class AttemptLogin
{
    use AsFake,
        AsObject,
        AuthenticatesUser;

    private static int $maxAttempts = 5;

    private LoginData $data;

    public function handle(LoginData $data): ?NewAccessToken
    {
        $this->data = $data;

        if ($this->hasTooManyLoginAttempts()) {
            $this->lockout();
        }

        if (! $this->attempt()) {
            $this->fail();
        }

        $this->reset();

        return $this->authenticate(Auth::user(), Channel::UserApp, $this->data->fromFrontend);
    }

    private function attempt(): bool
    {
        return Auth::attempt([
            'email' => $this->data->email,
            'password' => $this->data->password,
        ], $this->data->remember_me);
    }

    /**
     * mark login attempt as failed
     */
    private function fail()
    {
        $this->limiter()->hit($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => ['The provided credentials do not match our records.'],
        ]);
    }

    /**
     * lockout user due to too many login attempts
     */
    private function lockout()
    {
        $seconds = $this->limiter()->availableIn(
            $this->throttleKey()
        );

        throw ValidationException::withMessages([
            'email' => [
                trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => ceil($seconds / 60),
                ]),
            ],
        ])->status(Response::HTTP_TOO_MANY_REQUESTS);
    }

    /**
     * clear login attempts
     */
    private function reset()
    {
        $this->limiter()->clear($this->throttleKey());
    }

    private function hasTooManyLoginAttempts(): bool
    {
        return $this->limiter()
            ->tooManyAttempts(
                $this->throttleKey(),
                static::$maxAttempts
            );
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->data->email).'|'.$this->data->ip);
    }

    private function limiter(): RateLimiter
    {
        return app(RateLimiter::class);
    }
}
