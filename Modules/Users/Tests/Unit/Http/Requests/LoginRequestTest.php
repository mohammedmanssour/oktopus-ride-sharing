<?php

namespace Modules\Users\Tests\Unit\Http\Requests;

use Modules\Users\Http\Requests\LoginRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginRequestTest extends TestCase
{
    use TestsFormRequests;

    #[Test]
    public function can_pass_validation()
    {
        $this->formRequest(LoginRequest::class)
            ->post([
                'email' => fake()->email(),
                'password' => fake()->password(minLength: 8),
                'remember_me' => true,
            ])
            ->assertValidationPassed()
            ->assertValidationData(['email', 'password', 'remember_me']);
    }

    #[Test]
    #[DataProvider('invalidDataProvider')]
    public function can_not_pass_validation($data, $errors, $missing)
    {
        $this->formRequest(LoginRequest::class)
            ->post(value($data))
            ->assertValidationFailed()
            ->assertValidationErrors($errors)
            ->assertValidationErrorsMissing($missing);
    }

    public static function invalidDataProvider()
    {
        return [
            'No data is provided' => [
                'data' => [],
                'errors' => ['email', 'password'],
                'missing' => [],
            ],
            'Empty data is provided' => [
                'data' => [
                    'email' => '',
                    'password' => '',
                ],
                'errors' => ['email', 'password'],
                'missing' => [],
            ],
            'invalid data is provided' => [
                'data' => fn () => [
                    'email' => fake()->words(asText: true),
                    'password' => 'secret',
                ],
                'errors' => ['email', 'password'],
                'missing' => [],
            ],
        ];
    }
}
