<?php

namespace Modules\Shared\Concerns;

trait ShouldIncludeAllData
{
    private bool $shouldIncludeAllData = false;

    public function includeAllData(bool $shouldIncludeAllData = true): static
    {
        $this->shouldIncludeAllData = $shouldIncludeAllData;

        return $this;
    }
}
