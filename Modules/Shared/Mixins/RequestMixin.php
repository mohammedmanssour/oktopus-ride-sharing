<?php

namespace Modules\Shared\Mixins;

use Carbon\CarbonInterface;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Http\Client\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

class RequestMixin
{
    public function fromFrontend()
    {
        return fn () => EnsureFrontendRequestsAreStateful::fromFrontend($this);
    }

    public function isAdminRequest()
    {
        return function () {
            /** @var Request $this */
            $this->is('api/admin/*');
        };
    }

    public function startDate()
    {
        return function (?CarbonInterface $default = null): ?CarbonInterface {
            /** @var Illuminate\Http\Request $this */
            $date = $this->date('start_date', tz: $this->user()->getTimezone());
            if (! $date) {
                $date = $default;
            }

            return $date?->startOfDay();
        };
    }

    public function endDate()
    {
        return function (?CarbonInterface $default = null): ?CarbonInterface {
            /** @var Illuminate\Http\Request $this */
            $date = $this->date('end_date', tz: $this->user()->getTimezone());
            if (! $date) {
                $date = $default;
            }

            return $date?->endOfDay();
        };
    }

    public function datePeriod()
    {
        return function (?CarbonInterface $defaultStart = null, ?CarbonInterface $defaultEnd = null): CarbonPeriodImmutable {
            /** @var Illuminate\Http\Request $this */
            $startDate = $this->startDate($defaultStart);
            $endDate = $this->endDate($defaultEnd);

            if (! $startDate) {
                throw new \InvalidArgumentException('Start date is required');
            }

            return CarbonPeriodImmutable::between($startDate->utc(), $endDate?->utc());
        };
    }
}
