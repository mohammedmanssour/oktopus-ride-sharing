<?php

namespace Modules\Users\Actions;

use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Two\User as SocialUser;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Concerns\AuthenticatesUser;
use Modules\Users\Enums\Channel;
use Modules\Users\Models\User;

class LoginSocialUser
{
    use AsFake,
        AsObject,
        AuthenticatesUser;

    /**
     * Register or find the user, log them in, and bind the session to the user app.
     */
    public function handle(SocialUser $user, string $driver): User
    {
        $model = RegisterSocialUser::make()->handle($user, $driver);

        Auth::login($model);
        $this->authenticate($model, Channel::UserApp, fromFrontend: true);

        return $model;
    }
}
