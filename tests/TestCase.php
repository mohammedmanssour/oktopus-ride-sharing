<?php

namespace Tests;

use Database\Seeders\InstallSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Shared\Support\Money;

#[Seeder(InstallSeeder::class)]
abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /**
     * little help to dump DB queries
     */
    protected function dumpQueries()
    {
        DB::listen(fn ($q) => dump($q));
    }

    public function assertModelIs(Model $expected, Model $given)
    {
        $this->assertTrue(
            $given->is($expected),
            'The expected model is not the same as the given model'
        );
    }

    public function assertModelIsNot(Model $expected, Model $given)
    {
        $this->assertFalse(
            $given->is($expected),
            'The expected model is the same as the given model'
        );
    }

    public function assertPriceEquals(Money|float $expected, Money $given)
    {
        if (is_numeric($expected)) {
            $expected = Money::fromDecimal($expected);
        }
        $this->assertTrue($expected->equals($given), 'The expected price is not equal to the given price.');
    }
}
