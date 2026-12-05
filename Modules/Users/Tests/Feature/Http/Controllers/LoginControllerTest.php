<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Users\Actions\AttemptLoginWithRole;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Data\LoginData;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Events\UserLoggedIn;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\HasTestUser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginControllerTest extends TestCase
{
    use HasTestUser,
        RefreshDatabase;

    #[Test]
    public function it_logs_user_in()
    {
        Event::fake();

        AttemptLoginWithRole::mock()
            ->shouldReceive('handle')
            ->withArgs(fn (LoginData $data, Channel $channel): bool => $data->role === Role::Rider && $channel === Channel::UserApp)
            ->andReturn(null);

        $this->post(route('login.attempt'), [
            'email' => $this->user()->email,
            'password' => $this->user()->password,
        ])
            ->assertOk()
            ->assertHttpResource($this->user(), User::trnasformer());

        Event::assertDispatched(UserLoggedIn::class, fn (UserLoggedIn $event) => $event->user->email == $this->user()->email && $event->channel === Channel::UserApp);
    }

    #[Test]
    public function an_admin_logging_in_to_the_user_app_does_not_see_roles(): void
    {
        $admin = GrantRole::make()->handle(User::factory()->create(), Role::Admin);

        $this->postJson(route('login.attempt'), ['email' => $admin->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonMissingPath('data.roles');
    }
}
