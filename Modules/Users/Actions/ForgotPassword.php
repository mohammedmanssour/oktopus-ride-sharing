<?php

namespace Modules\Users\Actions;

use Illuminate\Support\Facades\Password;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Users\Data\ForgotPasswordData;
use Modules\Users\Models\User;
use Modules\Users\Notifications\ResetPasswordNotification;

class ForgotPassword
{
    use AsFake,
        AsObject;

    public function handle(ForgotPasswordData $data)
    {
        $user = $this->getUser($data);

        $this->sendResetPasswordNotification($user, Password::createToken($user));
    }

    protected function getUser(ForgotPasswordData $data): User
    {
        if (isset($data->user)) {
            return $data->user;
        }

        return User::query()->where('email', $data->email)->firstOrFail();
    }

    private function sendResetPasswordNotification(User $user, string $token)
    {
        $user->notify(
            new ResetPasswordNotification(
                $this->resetPasswordUrl($user, $token)
            )
        );
    }

    private function resetPasswordUrl(User $user, string $token): string
    {
        $query = http_build_query([
            'reset-token' => $token,
            'email' => $user->email,
        ]);

        return config('users.reset_password_url').'?'.$query;
    }
}
