<?php

namespace Modules\Users\Tests\Support;

/**
 * The test app carries the previous request's session and resolved guards into the next
 * request, so a token request would still run as the previous user, or through the
 * previous login's session. A real client sends neither; drop both between requests.
 */
trait StartsNextRequest
{
    protected function startNextRequest(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }
}
