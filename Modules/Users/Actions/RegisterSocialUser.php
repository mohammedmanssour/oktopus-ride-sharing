<?php

namespace Modules\Users\Actions;

use Laravel\Socialite\Two\User as SocialUser;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Models\User;

class RegisterSocialUser
{
    use AsFake,
        AsObject;

    public function handle(SocialUser $user, string $driver): User
    {
        $model = User::where("{$driver}_id", $user->getId())
            ->orWhere('email', $user->getEmail())
            ->first();

        if (! $model) {
            $model = new User;
            $model->email_verified_at = now();
        }

        $model->email = $user->getEmail();
        $model->setAttribute("{$driver}_id", $user->getId());
        $model->name = $user->getName();
        $model->timezone = 'UTC';
        $model->save();

        return $model;
    }
}
