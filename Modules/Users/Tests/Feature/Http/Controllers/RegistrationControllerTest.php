<?php

namespace Modules\Users\Tests\Feature\Http\Controllers;

use Arr;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegistrationControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_registers_user()
    {
        Event::fake([Registered::class]);

        $data = [
            'name' => fake()->name(),
            'email' => fake()->email(),
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'timezone' => fake()->timezone(),
        ];

        $this->post(route('register'), $data)
            ->assertCreated();

        $this->assertDatabaseHas('users', Arr::except($data, ['password', 'password_confirmation']));
        $user = User::query()->where('email', $data['email'])->firstOrFail();
        $this->assertSame(['rider'], $user->getRoleNames()->all());
        Event::assertDispatched(Registered::class, fn (Registered $event): bool => $event->user->is($user));
    }
}
