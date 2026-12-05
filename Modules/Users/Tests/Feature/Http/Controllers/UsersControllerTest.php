<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Channel;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;
use Modules\Users\Tests\Support\HasTestUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UsersControllerTest extends TestCase
{
    use HasTestUser,
        RefreshDatabase;

    #[Test]
    public function it_gets_user_information()
    {
        $this->user();
        $this->get(route('me'))
            ->assertOk()
            ->assertHttpResource($this->user(), User::trnasformer());
    }

    #[Test]
    #[DataProvider('channels')]
    public function a_token_from_any_channel_can_read_the_user(Channel $channel): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('app', [$channel->value]);

        $this->withToken($token->plainTextToken)
            ->getJson(route('me'))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    /**
     * @return array<string, array{Channel}>
     */
    public static function channels(): array
    {
        return array_combine(
            array_map(fn (Channel $channel) => $channel->value, Channel::cases()),
            array_map(fn (Channel $channel) => [$channel], Channel::cases()),
        );
    }

    #[Test]
    public function it_updates_user()
    {
        $this->user();
        $res = $this->put(route('me.update'), $data = [
            'name' => fake()->name(),
            'email' => fake()->email(),
            'current_password' => 'password',
            'password' => $password = fake()->password(minLength: 8),
            'password_confirmation' => $password,
            'timezone' => fake()->timezone(),
        ])
            ->assertOk();

        $this->assertEquals($data['name'], $this->user()->refresh()->name);
        $this->assertEquals($data['email'], $this->user()->email);
        $this->assertEquals($data['timezone'], $this->user()->timezone);
        $this->assertTrue(Hash::check($password, $this->user()->password));

        $res->assertHttpResource($this->user(), User::trnasformer());
    }

    #[Test]
    public function an_admin_on_the_user_app_does_not_see_roles(): void
    {
        Sanctum::actingAs(GrantRole::make()->handle(User::factory()->create(), Role::Admin), [Channel::UserApp->value]);

        $this->getJson(route('me'))
            ->assertOk()
            ->assertJsonMissingPath('data.roles');
    }

    #[Test]
    public function an_admin_on_the_admin_panel_sees_their_roles(): void
    {
        Sanctum::actingAs(GrantRole::make()->handle(User::factory()->create(), Role::Admin), [Channel::AdminPanel->value]);

        $this->getJson(route('me'))
            ->assertOk()
            ->assertJsonPath('data.roles', ['rider', 'admin']);
    }

    #[Test]
    public function an_admin_on_the_admin_panel_sees_their_roles_after_an_update(): void
    {
        Sanctum::actingAs(GrantRole::make()->handle(User::factory()->create(), Role::Admin), [Channel::AdminPanel->value]);

        $this->putJson(route('me.update'), ['name' => fake()->name()])
            ->assertOk()
            ->assertJsonPath('data.roles', ['rider', 'admin']);
    }
}
