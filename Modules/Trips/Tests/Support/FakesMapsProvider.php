<?php

namespace Modules\Trips\Tests\Support;

use Modules\Trips\Maps\FakeMapsProvider;

trait FakesMapsProvider
{
    /**
     * Puts a fake maps provider in the container and returns it, so the test can set its journey or its failure.
     * The fake sits behind the journey cache, as a real provider does.
     */
    protected function fakeMapsProvider(): FakeMapsProvider
    {
        return $this->app->instance(FakeMapsProvider::class, new FakeMapsProvider);
    }
}
