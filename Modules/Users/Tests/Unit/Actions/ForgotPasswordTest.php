<?php

namespace Modules\Users\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Users\Actions\ForgotPassword;
use Modules\Users\Data\ForgotPasswordData;
use Modules\Users\Models\User;
use Modules\Users\Notifications\ResetPasswordNotification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function will_generate_the_right_url()
    {
        $baseUrl = 'https://app.com/reset-password';
        config(['users.reset_password_url' => $baseUrl]);

        $user = User::factory()->make();

        $token = fake()->word();
        $url = invade(ForgotPassword::make())->resetPasswordUrl($user, $token);

        $query = http_build_query([
            'reset-token' => $token,
            'email' => $user->email,
        ]);

        $this->assertEquals($baseUrl.'?'.$query, $url);
    }

    #[Test]
    public function will_send_notification()
    {
        Notification::fake();
        $user = User::factory()->create();

        ForgotPassword::make()->handle(ForgotPasswordData::fromArray([
            'email' => $user->email,
        ]));

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }
}
