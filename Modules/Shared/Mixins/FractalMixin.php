<?php

namespace Modules\Shared\Mixins;

use Closure;
use Spatie\Fractal\Fractal;

class FractalMixin
{
    /**
     * Adds the includes to the parsed ones only when the condition holds. Null counts as false.
     */
    public function parseIncludesWhen(): Closure
    {
        /**
         * @param  array<int, string>|string  $includes
         */
        return function (?bool $condition, array|string $includes): Fractal {
            /** @var Fractal $this */
            return $condition ? $this->parseIncludes($includes) : $this;
        };
    }
}
