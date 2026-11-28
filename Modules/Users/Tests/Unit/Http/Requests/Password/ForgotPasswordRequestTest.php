<?php

namespace Modules\Users\Tests\Unit\Http\Requests\Password;

use Modules\Users\Http\Requests\Password\ForgotPasswordRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ForgotPasswordRequestTest extends TestCase
{
    use TestsFormRequests;
    use TestsFormRequests;

    #[Test]
    public function can_pass_validataion()
    {
        $this->formRequest(ForgotPasswordRequest::class)
            ->post([
                'email' => fake()->email(),
            ])
            ->assertValidationPassed();
    }

    #[Test]
    #[DataProvider('invalidDataProvider')]
    public function can_not_pass_validation($data)
    {
        $this->formRequest(ForgotPasswordRequest::class)
            ->post($data)
            ->assertValidationFailed()
            ->assertValidationErrors(['email']);
    }

    public static function invalidDataProvider()
    {
        return [
            'no email provided' => [
                'data' => [],
            ],
            'invalid email provided' => [
                'data' => [
                    'email' => 'some test',
                ],
            ],
        ];
    }
}
