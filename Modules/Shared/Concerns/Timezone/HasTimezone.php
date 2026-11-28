<?php

namespace Modules\Shared\Concerns\Timezone;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

trait HasTimezone
{
    /*-----------------------------------------------------
    * Methods
    -----------------------------------------------------*/
    public function getTimezone(): string
    {
        return $this->timezone ?? config('app.timezone');
    }

    public function now(): CarbonInterface
    {
        return now($this->getTimezone());
    }

    public function today(): CarbonInterface
    {
        return today($this->getTimezone());
    }

    /**
     * the start of day per the specific timezone
     */
    public function startOfDay($date = 'now'): CarbonInterface
    {
        return Date::parse($date)->useUserTimezone($this)->startOfDay();
    }

    /**
     * the end of day per the specific timezone
     */
    public function endOfDay($date = 'now'): CarbonInterface
    {
        return Date::parse($date)->useUserTimezone($this)->endOfDay();
    }
}
