<?php

namespace Modules\Users\Mixins;

use Closure;
use Illuminate\Http\Request;
use Modules\Users\Data\CredentialData;

class RequestMixin
{
    /**
     * The current user and the channel of their credential, read once per request.
     */
    public function credential(): Closure
    {
        return function (): ?CredentialData {
            /** @var Request $this */
            return once(fn () => CredentialData::fromRequest($this));
        };
    }
}
