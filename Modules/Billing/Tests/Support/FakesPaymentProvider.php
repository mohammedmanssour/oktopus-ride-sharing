<?php

namespace Modules\Billing\Tests\Support;

use Modules\Billing\Payments\FakePaymentProvider;

trait FakesPaymentProvider
{
    /**
     * Puts a fake payment provider in the container and returns it, so the test can set what its
     * sub-services answer or make them fail.
     */
    protected function fakePaymentProvider(): FakePaymentProvider
    {
        return $this->app->instance(FakePaymentProvider::class, new FakePaymentProvider);
    }
}
