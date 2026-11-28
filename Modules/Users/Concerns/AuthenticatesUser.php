<?php

namespace Modules\Users\Concerns;

use Illuminate\Support\Facades\Session;
use Laravel\Sanctum\NewAccessToken;
use Modules\Users\Models\User;

trait AuthenticatesUser
{
    protected function authenticate(User $user, bool $fromFrontend = false): ?NewAccessToken
    {
        if ($fromFrontend) {
            Session::regenerate();

            return null;
        }

        return $user->createToken('app');
    }
}
