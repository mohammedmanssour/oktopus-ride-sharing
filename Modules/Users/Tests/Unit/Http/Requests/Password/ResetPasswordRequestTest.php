<?php

namespace Modules\Users\Tests\Unit\Http\Requests\Password;

use Modules\Users\Http\Requests\Password\ResetPasswordRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ResetPasswordRequestTest extends TestCase
{
    use TestsFormRequests;

    #[Test]
    public function it_pass_validation()
    {
        $this->formRequest(ResetPasswordRequest::class)
            ->post([
                'token' => '123',
                'email' => fake()->email(),
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ])
            ->assertValidationPassed();
    }

    #[Test]
    #[DataProvider('invalidDataProvider')]
    public function it_does_not_pass_validation($data, $errors, $missing)
    {
        $this->formRequest(ResetPasswordRequest::class)
            ->post($data)
            ->assertValidationFailed()
            ->assertValidationErrors($errors)
            ->assertValidationErrorsMissing($missing);
    }

    public static function invalidDataProvider()
    {
        return [
            'no data is provided' => [
                'data' => [],
                'errors' => ['token', 'email', 'password'],
                'missing' => [],
            ],
            'empty data is provided' => [
                'data' => [
                    'token' => '',
                    'email' => '',
                    'password' => '',
                ],
                'errors' => ['token', 'email', 'password'],
                'missing' => [],
            ],
            'invalid data provided' => [
                'data' => [
                    'token' => '123',
                    'email' => 'email',
                    'password' => '123',
                    'password_confirmation' => '',
                ],
                'errors' => ['email', 'password'],
                'missing' => ['token'],
            ],
        ];
    }
}
