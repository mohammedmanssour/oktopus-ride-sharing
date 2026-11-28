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
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;

/**
 * Log an admin in to the admin panel. A non-admin gets the same refusal as a wrong
 * password, and is checked before any login so they never end up authenticated.
 */
class AttemptAdminLogin
{
    use AsFake,
        AsObject,
        AuthenticatesUser,
        ThrottlesLogins;

    public function handle(LoginData $data): ?NewAccessToken
    {
        $this->ensureIsNotLockedOut($data);

        $user = $this->findAdminByCredentials($data);

        if (! $user) {
            $this->failLogin($data);
        }

        $this->clearLoginAttempts($data);

        Auth::login($user, $data->remember_me);

        return $this->authenticate($user, Channel::AdminPanel, $data->fromFrontend);
    }

    private function findAdminByCredentials(LoginData $data): ?User
    {
        if (! Auth::validate(['email' => $data->email, 'password' => $data->password])) {
            return null;
        }

        /** @var User $user */
        $user = Auth::getLastAttempted();

        return $user->hasRole(Role::Admin) ? $user : null;
    }
}
