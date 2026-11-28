<?php

namespace Modules\Users\Actions;

use Illuminate\Support\Facades\Password;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Data\ResetPasswordData;
use Modules\Users\Models\User;

class ResetPassword
{
    use AsFake,
        AsObject;

    public function handle(ResetPasswordData $data): User
    {
        $user = $this->getUserByEmail($data->email);

        $token = Password::tokenExists($user, $data->token);
        abort_if(! $token, 404);

        $user->password = $data->password;
        $user->save();

        Password::deleteToken($user);

        return $user;
    }

    private function getUserByEmail(string $email): ?User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }
}
