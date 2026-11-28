<?php

namespace Modules\Shared\Tests\Unit\Mixins;

use League\Fractal\Resource\Primitive;
use League\Fractal\TransformerAbstract;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FractalMixinTest extends TestCase
{
    #[Test]
    public function a_true_condition_adds_its_includes_to_the_parsed_ones(): void
    {
        $data = fractal()->item(['id' => 1], $this->transformer())
            ->parseIncludes('first')
            ->parseIncludesWhen(true, ['second'])
            ->toArray()['data'];

        $this->assertSame(['id' => 1, 'first' => 'first', 'second' => 'second'], $data);
    }

    #[Test]
    public function a_false_condition_adds_nothing(): void
    {
        $data = fractal()->item(['id' => 1], $this->transformer())
            ->parseIncludes('first')
            ->parseIncludesWhen(false, ['second'])
            ->toArray()['data'];

        $this->assertSame(['id' => 1, 'first' => 'first'], $data);
    }

    private function transformer(): TransformerAbstract
    {
        return new class extends TransformerAbstract
        {
            protected array $availableIncludes = ['first', 'second'];

            /**
             * @param  array{id: int}  $item
             * @return array{id: int}
             */
            public function transform(array $item): array
            {
                return $item;
            }

            public function includeFirst(): Primitive
            {
                return $this->primitive('first');
            }

            public function includeSecond(): Primitive
            {
                return $this->primitive('second');
            }
        };
    }
}
