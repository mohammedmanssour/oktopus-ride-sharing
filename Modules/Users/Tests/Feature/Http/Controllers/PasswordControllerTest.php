<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Users\Actions\ForgotPassword;
use Modules\Users\Actions\ResetPassword;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PasswordControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_requests_password_reset()
    {
        $email = fake()->email();
        ForgotPassword::mock()->shouldReceive('handle')->withArgs(fn ($data) => $data->email == $email)->once();

        $this->post(
            route('forgot-password'),
            ['email' => $email]
        )
            ->assertNoContent();
    }

    #[Test]
    public function it_resets_password()
    {
        ResetPassword::mock()->shouldReceive('handle')->once()->andReturn($user = User::factory()->create());

        $this->post(
            route('reset-password'),
            [
                'email' => fake()->email(),
                'token' => '123',
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ]
        )
            ->assertNoContent();
    }
}
