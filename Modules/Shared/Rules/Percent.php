<?php

namespace Modules\Shared\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;
use Modules\Shared\Support\Percentage;

/**
 * Passes a percent number that Percentage::fromPercent() accepts: 0 to 100, up to two decimals.
 */
class Percent implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->isPercent($value)) {
            $fail('The :attribute must be a percent from 0 to 100 with up to two decimals.');
        }
    }

    private function isPercent(mixed $value): bool
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return false;
        }

        try {
            Percentage::fromPercent($value);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }
}
