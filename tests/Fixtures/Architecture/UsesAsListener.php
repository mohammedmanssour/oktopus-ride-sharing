<?php

namespace Tests\Fixtures\Architecture;

use Lorisleiva\Actions\Concerns\AsListener;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Breaks the "actions use only AsObject and AsFake" rule on purpose, so the architecture test can prove it catches it.
 */
class UsesAsListener
{
    use AsListener,
        AsObject;
}
