<?php

namespace Modules\Users\Tests\Feature\Http\Middleware;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Users\Enums\Channel;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RequireChannelTest extends TestCase
{
    use RefreshDatabase;

    private const string GUARDED_URI = '/api/_test/admin-panel-only';

    private const array FROM_FRONTEND = ['Referer' => 'http://localhost'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost']]);

        Route::middleware(['api', 'auth:sanctum', 'channel:admin-panel'])
            ->get(self::GUARDED_URI, fn () => response()->noContent());
    }

    #[Test]
    public function a_user_app_token_is_forbidden(): void
    {
        $token = User::factory()->create()->createToken('app', [Channel::UserApp->value]);

        $this->withToken($token->plainTextToken)
            ->getJson(self::GUARDED_URI)
            ->assertForbidden();
    }

    #[Test]
    public function an_admin_panel_token_passes(): void
    {
        $token = User::factory()->create()->createToken('app', [Channel::AdminPanel->value]);

        $this->withToken($token->plainTextToken)
            ->getJson(self::GUARDED_URI)
            ->assertNoContent();
    }

    #[Test]
    public function a_session_from_the_user_login_is_forbidden_although_its_token_can_do_anything(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'password',
        ], self::FROM_FRONTEND)->assertOk();

        $this->assertSame(Channel::UserApp->value, session('channel'));

        $this->getJson(self::GUARDED_URI, self::FROM_FRONTEND)
            ->assertForbidden();

        $this->assertTrue(auth()->user()->tokenCan(Channel::AdminPanel->value));
    }

    #[Test]
    public function a_session_bound_to_the_admin_panel_passes(): void
    {
        $this->actingAs(User::factory()->create())
            ->withSession(['channel' => Channel::AdminPanel->value])
            ->getJson(self::GUARDED_URI, self::FROM_FRONTEND)
            ->assertNoContent();
    }

    #[Test]
    public function a_guest_is_unauthenticated(): void
    {
        $this->getJson(self::GUARDED_URI)->assertUnauthorized();
    }
}
