<?php

namespace Modules\Users\Tests\Unit\Http\Requests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Users\Http\Requests\RegistrationRequest;
use Modules\Users\Models\User;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegistrationRequestTest extends TestCase
{
    use RefreshDatabase, TestsFormRequests;

    #[Test]
    public function can_pass_validation()
    {
        $this->formRequest(RegistrationRequest::class)
            ->post([
                'name' => fake()->name(),
                'email' => fake()->email(),
                'password' => $password = fake()->password(minLength: 8),
                'password_confirmation' => $password,
                'timezone' => fake()->timezone(),
            ])
            ->assertValidationPassed()
            ->assertValidationData(['name', 'email', 'password', 'timezone']);
    }

    #[Test]
    #[DataProvider('invalidDataProvider')]
    public function can_not_pass_validation($data, $errors, $missing)
    {
        $this->formRequest(RegistrationRequest::class)
            ->post(value($data))
            ->assertValidationFailed()
            ->assertValidationErrors($errors)
            ->assertValidationErrorsMissing($missing);
    }

    public static function invalidDataProvider()
    {
        return [
            'No Data is provided' => [
                'data' => [],
                'errors' => ['name', 'email', 'password'],
                'missing' => [],
            ],
            'empty data is provided' => [
                'data' => [
                    'name' => '',
                    'email' => '',
                    'password' => '',
                    'timezone' => '',
                ],
                'errors' => ['name', 'email', 'password', 'timezone'],
                'missing' => [],
            ],
            'invalid data is provided' => [
                'data' => fn () => [
                    'email' => fake()->words(asText: true),
                    'password' => 'secret',
                    'timezone' => fake()->word(),
                ],
                'errors' => ['name', 'email', 'password', 'timezone'],
                'missing' => [],
            ],
            'password and password confirmation does not match' => [
                'data' => fn () => [
                    'name' => fake()->name(),
                    'email' => fake()->email(),
                    'password' => 'secret123',
                    'password_confirmation' => 'secret122',
                    'timezone' => fake()->timezone(),
                ],
                'errors' => ['password'],
                'missing' => ['name', 'email', 'timezone'],
            ],
            'email is not unique' => [
                'data' => function () {
                    $user = User::factory()->create();

                    return [
                        'name' => fake()->name(),
                        'email' => $user->email,
                        'password' => 'secret123',
                        'password_confirmation' => 'secret123',
                        'timezone' => fake()->timezone(),
                    ];
                },
                'errors' => ['email'],
                'missing' => ['name', 'password', 'timezone'],
            ],
        ];
    }

    #[Test]
    public function can_not_pass_validation_if_email_exists()
    {
        User::factory()->create([
            'email' => 'hello@mohammedmanssour.me',
        ]);

        $this->formRequest(RegistrationRequest::class)
            ->post([
                'email' => 'hello@mohammedmanssour.me',
            ])
            ->assertValidationFailed()
            ->assertValidationErrors(['email']);
    }
}
