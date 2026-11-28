<?php

namespace Modules\Shared\Concerns;

trait EnableSometimes
{
    protected $enableSometimes = true;

    protected function withSometimes($rules): array
    {
        if ($this->enableSometimes) {
            return [
                'sometimes',
                ...$rules,
            ];
        }

        return $rules;
    }
}
