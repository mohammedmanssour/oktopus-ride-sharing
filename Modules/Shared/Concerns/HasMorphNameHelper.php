<?php

namespace Modules\Shared\Concerns;

trait HasMorphNameHelper
{
    public static function morphName(): string
    {
        return (new static)->getMorphClass();
    }
}
