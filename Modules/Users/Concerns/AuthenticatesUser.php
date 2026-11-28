<?php

namespace Modules\Users\Concerns;

use Illuminate\Support\Facades\Session;
use Laravel\Sanctum\NewAccessToken;
use Modules\Users\Enums\Channel;
use Modules\Users\Models\User;

trait AuthenticatesUser
{
    /**
     * Bind the credential to the channel: the session's `channel` key for a
     * session login, the token's only ability for a token login.
     */
    protected function authenticate(User $user, Channel $channel, bool $fromFrontend = false): ?NewAccessToken
    {
        if ($fromFrontend) {
            Session::regenerate();
            Session::put('channel', $channel->value);

            return null;
        }

        return $user->createToken('app', [$channel->value]);
    }
}
