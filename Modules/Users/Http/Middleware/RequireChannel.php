<?php

namespace Modules\Users\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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
        abort_unless($request->credential()?->isChannel(Channel::from($channel)), Response::HTTP_FORBIDDEN);

        return $next($request);
    }
}
