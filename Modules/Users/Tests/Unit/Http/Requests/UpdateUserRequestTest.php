<?php

namespace Modules\Users\Tests\Unit\Http\Requests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Modules\Users\Http\Requests\UpdateUserRequest;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\HasTestUser;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UpdateUserRequestTest extends TestCase
{
    use HasTestUser, RefreshDatabase, TestsFormRequests;

    #[Test]
    #[DataProvider('validDataProvider')]
    public function it_pass_validation($data, $validated, $missing)
    {
        $this->formRequest(UpdateUserRequest::class)
            ->post(value($data, $this->user()))
            ->assertValidationPassed()
            ->assertValidationData($validated)
            ->assertValidationDataMissing($missing);
    }

    public static function validDataProvider()
    {
        return [
            'no data provided' => [
                'data' => [],
                'validated' => [],
                'missing' => ['name', 'email', 'password', 'timezone', 'current_password'],
            ],
            'data provided without new password' => [
                'data' => fn () => [
                    'name' => fake()->name(),
                    'email' => fake()->email(),
                    'timezone' => fake()->timezone(),
                    'profile_picture' => UploadedFile::fake()->create('img.png', 512),
                    'bio' => fake()->sentence(),
                ],
                'validated' => ['name', 'email', 'timezone', 'profile_picture', 'bio'],
                'missing' => ['password', 'current_password'],
            ],
            'new password' => [
                'data' => fn () => [
                    'current_password' => 'password',
                    'password' => 'secret123',
                    'password_confirmation' => 'secret123',
                ],
                'validated' => ['password', 'current_password'],
                'missing' => ['name', 'email', 'timezone', 'profile_picture', 'bio'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidDataProvider')]
    public function it_does_not_pass_validation($data, $errors, $missing)
    {
        $this->user();
        $this->formRequest(UpdateUserRequest::class)
            ->post(value($data))
            ->assertValidationFailed()
            ->assertValidationErrors($errors)
            ->assertValidationErrorsMissing($missing);
    }

    public static function invalidDataProvider()
    {
        return [
            'data is required' => [
                'data' => [
                    'name' => '',
                    'email' => '',
                    'timezone' => '',
                    'bio' => '',
                    'profile_picture' => '',
                    'password' => '',
                    'current_password' => '',
                ],
                'errors' => ['name', 'email', 'timezone', 'password', 'current_password', 'bio', 'profile_picture'],
                'missing' => [],
            ],
            'email is not a valid email' => [
                'data' => fn () => [
                    'email' => fake()->words(asText: true),
                ],
                'errors' => ['email'],
                'missing' => ['name', 'timezone', 'password', 'current_password'],
            ],
            'email is not unique' => [
                'data' => function () {
                    $user = User::factory()->create();

                    return [
                        'email' => $user->email,
                    ];
                },
                'errors' => ['email'],
                'missing' => ['name', 'timezone', 'password', 'current_password'],
            ],
            'timezone is not a valid timezone' => [
                'data' => fn () => [
                    'timezone' => fake()->words(asText: true),
                ],
                'errors' => ['timezone'],
                'missing' => ['name', 'email', 'password', 'current_password'],
            ],
            'current_password is not valid' => [
                'data' => fn () => [
                    'current_password' => fake()->words(asText: true),
                ],
                'errors' => ['current_password', 'password'],
                'missing' => ['name', 'email', 'timezone'],
            ],
            'password and confirmation do not match' => [
                'data' => fn () => [
                    'password' => fake()->words(asText: true),
                    'password_confirmation' => fake()->words(asText: true),
                ],
                'errors' => ['current_password', 'password'],
                'missing' => ['name', 'email', 'timezone'],
            ],
            'profile_picture is not a valid image' => [
                'data' => [
                    'profile_picture' => 'file.png',
                ],
                'errors' => ['profile_picture'],
                'missing' => ['name', 'email', 'timezone', 'missing'],
            ],
            'profile_picture is not a valid image file' => [
                'data' => fn () => [
                    'profile_picture' => UploadedFile::fake()->create('some.csv'),
                ],
                'errors' => ['profile_picture'],
                'missing' => ['name', 'email', 'timezone', 'missing'],
            ],
            'profile_picture is greater than max size' => [
                'data' => fn () => [
                    'profile_picture' => UploadedFile::fake()->create('img.png', 5121),
                ],
                'errors' => ['profile_picture'],
                'missing' => ['name', 'email', 'timezone', 'missing'],
            ],
        ];
    }
}
