<?php

namespace Modules\Users\Actions;

use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\NewAccessToken;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Concerns\AuthenticatesUser;
use Modules\Users\Concerns\ThrottlesLogins;
use Modules\Users\Data\LoginData;
use Modules\Users\Enums\Channel;
use Modules\Users\Models\User;

/**
 * Log a user in to one channel, which admits the role in the login data (ADR 0001): the user app admits
 * riders, the admin panel admins, the driver app drivers. A user without the role gets
 * the same refusal as a wrong password, and is checked before any login so they never
 * end up authenticated.
 */
class AttemptLoginWithRole
{
    use AsFake,
        AsObject,
        AuthenticatesUser,
        ThrottlesLogins;

    public function handle(LoginData $data, Channel $channel): ?NewAccessToken
    {
        $this->ensureIsNotLockedOut($data);

        $user = $this->findUserWithRoleByCredentials($data);

        if (! $user) {
            $this->failLogin($data);
        }

        $this->clearLoginAttempts($data);

        Auth::login($user, $data->remember_me);

        return $this->authenticate($user, $channel, $data->fromFrontend);
    }

    private function findUserWithRoleByCredentials(LoginData $data): ?User
    {
        if (! Auth::validate(['email' => $data->email, 'password' => $data->password])) {
            return null;
        }

        /** @var User $user */
        $user = Auth::getLastAttempted();

        return $user->hasRole($data->role) ? $user : null;
    }
}
