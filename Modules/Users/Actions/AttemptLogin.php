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

class AttemptLogin
{
    use AsFake,
        AsObject,
        AuthenticatesUser,
        ThrottlesLogins;

    public function handle(LoginData $data): ?NewAccessToken
    {
        $this->ensureIsNotLockedOut($data);

        if (! Auth::attempt(['email' => $data->email, 'password' => $data->password], $data->remember_me)) {
            $this->failLogin($data);
        }

        $this->clearLoginAttempts($data);

        return $this->authenticate(Auth::user(), Channel::UserApp, $data->fromFrontend);
    }
}
