<?php

namespace Modules\Users\Tests\Unit\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Mockery;
use Modules\Users\Actions\ResetPassword;
use Modules\Users\Data\ResetPasswordData;
use Modules\Users\Tests\Support\HasTestUser;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ResetPasswordTest extends TestCase
{
    use HasTestUser,
        RefreshDatabase;

    #[Test]
    public function it_fails_because_user_was_not_found()
    {
        $this->expectException(ModelNotFoundException::class);
        ResetPassword::make()->handle(
            ResetPasswordData::fromArray([
                'token' => '123',
                'email' => fake()->email(),
                'password' => '123',
            ])
        );
    }

    #[Test]
    public function it_fails_because_token_was_not_found()
    {
        $this->expectException(NotFoundHttpException::class);

        ResetPassword::make()->handle(ResetPasswordData::fromArray([
            'token' => '123',
            'email' => $this->user()->email,
        ]));
    }

    #[Test]
    public function it_resets_user_password()
    {
        $mock = Mockery::mock();
        $mock->shouldReceive('tokenExists')->once()->andReturn(true);
        $mock->shouldReceive('deleteToken')->once()->andReturn(true);
        Password::swap($mock);

        ResetPassword::make()->handle(ResetPasswordData::fromArray([
            'token' => '123',
            'email' => $this->user()->email,
            'password' => '123',
        ]));

        $this->assertTrue(Hash::check('123', $this->user()->refresh()->password));
    }
}
