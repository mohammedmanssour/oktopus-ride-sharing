<?php

namespace Modules\Shared\Tests\Unit\Fixtures\Timezone;

use Illuminate\Support\Fluent;
use Modules\Shared\Concerns\Timezone\HasTimezone as TimezoneHasTimezone;

class HasTimezone extends Fluent
{
    use TimezoneHasTimezone;
}
