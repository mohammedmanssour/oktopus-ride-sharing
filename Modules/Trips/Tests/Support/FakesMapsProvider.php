<?php

namespace Modules\Trips\Tests\Support;

use Modules\Trips\Contracts\MapsProvider;
use Modules\Trips\Maps\FakeMapsProvider;

trait FakesMapsProvider
{
    /**
     * Puts a fake maps provider in the container and returns it, so the test can set its journey or its failure.
     */
    protected function fakeMapsProvider(): FakeMapsProvider
    {
        return $this->app->instance(MapsProvider::class, new FakeMapsProvider);
    }
}
