<?php

namespace Modules\Users\Concerns;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Users\Data\LoginData;

/**
 * One throttle bucket per `email|ip`, shared by every login endpoint, so an attacker
 * does not get a fresh set of attempts on each one.
 */
trait ThrottlesLogins
{
    private static int $maxLoginAttempts = 5;

    /**
     * Refuse the login with a 429 when the bucket is full.
     */
    protected function ensureIsNotLockedOut(LoginData $data): void
    {
        if (! $this->limiter()->tooManyAttempts($this->throttleKey($data), self::$maxLoginAttempts)) {
            return;
        }

        $seconds = $this->limiter()->availableIn($this->throttleKey($data));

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
     * Count the attempt against the bucket and refuse it with the generic message.
     */
    protected function failLogin(LoginData $data): never
    {
        $this->limiter()->hit($this->throttleKey($data));

        throw ValidationException::withMessages([
            'email' => ['The provided credentials do not match our records.'],
        ]);
    }

    protected function clearLoginAttempts(LoginData $data): void
    {
        $this->limiter()->clear($this->throttleKey($data));
    }

    private function throttleKey(LoginData $data): string
    {
        return Str::transliterate(Str::lower($data->email).'|'.$data->ip);
    }

    private function limiter(): RateLimiter
    {
        return app(RateLimiter::class);
    }
}
