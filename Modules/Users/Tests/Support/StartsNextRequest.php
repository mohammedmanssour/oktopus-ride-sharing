<?php

namespace Modules\Users\Tests\Support;

/**
 * The test app carries the previous request's session, resolved guards and default guard
 * into the next request, so a token request would still run as the previous user, or through
 * the previous login's session, and a login after an `auth:sanctum` request would validate
 * against the sanctum guard. A real client sends none of these; drop them between requests.
 */
trait StartsNextRequest
{
    protected function startNextRequest(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
    }
}
