<?php

namespace Modules\Shared\Tests\Unit\Rules;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Mockery\MockInterface;
use Modules\Shared\Rules\ArrayValidationRules;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ArrayValidationRulesTest extends TestCase
{
    private array $rules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rules = [
            'group' => ['required', 'array'],
            'group.*' => ['required', $this->rule()],
        ];
    }

    #[Test]
    public function it_pass_validation_and_return_the_validated_data()
    {
        $validator = Validator::make($data = [
            'group' => [
                ['key' => 1],
                ['key' => 1, 'key2' => 2, 'key3' => 3],
            ],
        ], $this->rules);

        $this->assertTrue($validator->passes());

        $validated = $validator->validated();
        $this->assertEquals($data['group'][0], $validated['group'][0]);
        $this->assertEquals(
            Arr::except($data['group'][1], 'key3'),
            $validated['group'][1]
        );
    }

    #[Test]
    public function it_does_not_pass_validation()
    {
        $validator = Validator::make($data = [
            'group' => [
                ['key' => ''],
                ['key' => 1, 'key2' => '', 'key3' => 3],
            ],
        ], $this->rules);

        $this->assertFalse($validator->passes());
        $this->assertTrue($validator->errors()->has('group.0.key'));
        $this->assertTrue($validator->errors()->has('group.1.key2'));
    }

    private function rule(): ArrayValidationRules|MockInterface
    {
        return once(
            fn () => $this->mock(ArrayValidationRules::class, function (MockInterface $mock) {
                $mock->makePartial();

                $mock->shouldReceive('rules')
                    ->twice()
                    ->andReturn([
                        'key' => ['required'],
                        'key2' => ['sometimes', 'required'],
                    ]);

                $mock->shouldReceive('message')
                    ->andReturn('Array test validation');
            })
        );
    }
}
