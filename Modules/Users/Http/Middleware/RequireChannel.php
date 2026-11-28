<?php

namespace Modules\Users\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Users\Enums\Channel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when its credential was issued for the given
 * channel (ADR 0001). Use after auth:sanctum, as `channel:admin-panel`.
 */
class RequireChannel
{
    public function handle(Request $request, Closure $next, string $channel): Response
    {
        abort_unless($this->carriesChannel($request, Channel::from($channel)), Response::HTTP_FORBIDDEN);

        return $next($request);
    }

    /**
     * A session request gets a TransientToken whose can() is always true, so
     * only a real PersonalAccessToken is asked; a session is checked by its key.
     * A session without a user never passes.
     */
    private function carriesChannel(Request $request, Channel $channel): bool
    {
        $user = $request->user();

        if (! $user) {
            return false;
        }

        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            return $token->can($channel->value);
        }

        return $request->hasSession()
            && $request->session()->get('channel') === $channel->value;
    }
}
