<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Modules\Users\Enums\Channel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SocialLoginControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_google_login_binds_the_session_to_the_user_app(): void
    {
        config(['sanctum.stateful' => ['localhost']]);
        Socialite::shouldReceive('driver->stateless->user')
            ->andReturn((new SocialUser)->map(['id' => 'google-123', 'email' => 'sam@example.com', 'name' => 'Sam Google']));

        $this->get(route('login.google.attempt', ['provider' => 'google']), ['Referer' => 'http://localhost'])
            ->assertRedirect();

        $this->assertAuthenticated();
        $this->assertSame(Channel::UserApp->value, session('channel'));
    }
}
